<?php

namespace App\Services\Ozon;

use App\Models\AdCampaign;
use App\Models\AdCampaignStat;
use App\Models\Seller;
use App\Models\SyncRun;
use App\Services\Sync\SyncRecorder;
use App\Support\Cabinet\AdStatus;
use App\Support\Cabinet\AdType;
use Carbon\CarbonImmutable;

/**
 * Loads Ozon Performance campaigns and daily statistics.
 */
class OzonAdvertisingSyncService
{
    public function __construct(private readonly OzonPerformanceReportParser $parser) {}

    /**
     * @return array{records: int, synced_at: string}
     */
    public function sync(Seller $store, ?SyncRecorder $recorder = null): array
    {
        if ($store->marketplace !== 'ozon' || $store->data_source !== 'ozon') {
            throw new OzonApiException(0, __('mypolka.stores.syncCatalog.unsupported'));
        }

        if (! $store->hasPerformanceCredentials()) {
            throw new OzonApiException(0, __('mypolka.stores.connection.missingCredentials'));
        }

        $client = new OzonPerformanceClient($store, null, $recorder);
        $campaigns = $client->campaigns();
        $now = CarbonImmutable::now();
        $records = 0;
        $models = [];

        foreach ($campaigns as $campaign) {
            if (! is_array($campaign)) {
                continue;
            }

            $externalId = (string) ($campaign['id'] ?? '');

            if ($externalId === '') {
                continue;
            }

            $models[$externalId] = $this->upsertCampaign($store, $externalId, $campaign, $now);
            $records++;
        }

        if ($models !== []) {
            $campaignIds = array_keys($models);
            $timezone = 'Europe/Moscow';
            $today = CarbonImmutable::now($timezone)->startOfDay();
            $lastRun = $recorder?->isReconciliation()
                ? null
                : SyncRun::query()
                    ->where('seller_id', $store->id)
                    ->where('type', 'advertising')
                    ->where('status', SyncRun::STATUS_SUCCESS)
                    ->latest('finished_at')
                    ->first();
            $lookback = max(1, (int) config('ozon.sync.types.advertising.lookback_days', 365));
            $from = $lastRun?->finished_at !== null
                ? CarbonImmutable::instance($lastRun->finished_at)
                    ->setTimezone($timezone)
                    ->subDays(3)
                    ->startOfDay()
                : $today->subDays($lookback - 1)->startOfDay();
            $to = $today;

            if ($from->gt($to)) {
                $from = $to;
            }

            foreach (self::reportChunks($from, $to) as [$chunkFrom, $chunkTo]) {
                $uuid = $client->submitStatistics(
                    $campaignIds,
                    $chunkFrom->toDateString(),
                    $chunkTo->toDateString(),
                    'DATE',
                );
                $link = $this->waitForReport($client, $uuid);
                $report = $client->statisticsReport($link);
                $parsed = $this->parser->parse($report['body'], $report['content_type'], $campaignIds);

                foreach ($parsed as $campaignId => $rows) {
                    $campaign = $models[(string) $campaignId] ?? null;

                    if ($campaign === null) {
                        continue;
                    }

                    foreach ($rows as $row) {
                        $this->storeStat($store, $campaign, $row);
                        $records++;
                    }
                }

                $recorder?->progress(null, $records);
            }
        }

        return [
            'records' => $records,
            'synced_at' => $now->toDateTimeString(),
        ];
    }

    /**
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    public static function reportChunks(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $start = $from->startOfDay();
        $end = $to->startOfDay();
        $maxDays = max(1, (int) config('ozon.sync.types.advertising.max_report_days', 62));
        $chunks = [];

        while ($start->lte($end)) {
            $chunkEnd = $start->addDays($maxDays - 1);

            if ($chunkEnd->gt($end)) {
                $chunkEnd = $end;
            }

            $chunks[] = [$start, $chunkEnd];
            $start = $chunkEnd->addDay();
        }

        return $chunks;
    }

    /**
     * @param  array<string, mixed>  $campaign
     */
    private function upsertCampaign(
        Seller $store,
        string $externalId,
        array $campaign,
        CarbonImmutable $now,
    ): AdCampaign {
        $type = AdType::fromOzonType((string) ($campaign['advObjectType'] ?? ''));
        $status = AdStatus::fromOzonStatus((string) ($campaign['state'] ?? ''));

        return AdCampaign::query()->updateOrCreate(
            [
                'seller_id' => $store->id,
                'marketplace' => 'ozon',
                'external_campaign_id' => $externalId,
            ],
            [
                'name' => filled($campaign['title'] ?? null)
                    ? (string) $campaign['title']
                    : $externalId,
                'type' => $type->value,
                'raw_type' => isset($campaign['advObjectType']) ? (string) $campaign['advObjectType'] : null,
                'payment_type' => isset($campaign['paymentType']) ? (string) $campaign['paymentType'] : null,
                'status' => $status->value,
                'raw_status' => isset($campaign['state']) ? (string) $campaign['state'] : null,
                'currency' => $store->currency_code ?: 'RUB',
                'budget' => $this->budget($campaign['budget'] ?? null),
                'daily_budget' => $this->budget($campaign['dailyBudget'] ?? null),
                'weekly_budget' => $this->budget($campaign['weeklyBudget'] ?? null),
                'starts_at' => $this->date($campaign['fromDate'] ?? null),
                'ends_at' => $this->date($campaign['toDate'] ?? null),
                'placement' => isset($campaign['placement']) ? (string) $campaign['placement'] : null,
                'product_autopilot_strategy' => isset($campaign['productAutopilotStrategy'])
                    ? (string) $campaign['productAutopilotStrategy']
                    : null,
                'raw_payload' => $campaign,
                'synced_at' => $now,
            ],
        );
    }

    /**
     * @param  array{date: string, impressions: int, clicks: int, spend: float, orders: int, revenue: float}  $row
     */
    private function storeStat(Seller $store, AdCampaign $campaign, array $row): void
    {
        $impressions = max(0, (int) $row['impressions']);
        $clicks = max(0, (int) $row['clicks']);
        $spend = round(max(0.0, (float) $row['spend']), 2);
        $orders = max(0, (int) $row['orders']);
        $revenue = round(max(0.0, (float) $row['revenue']), 2);

        $stat = AdCampaignStat::query()
            ->where('campaign_id', $campaign->id)
            ->whereDate('date', $row['date'])
            ->first();
        $attributes = [
            'seller_id' => $store->id,
            'marketplace' => 'ozon',
            'impressions' => $impressions,
            'clicks' => $clicks,
            'spend' => $spend,
            'orders' => $orders,
            'revenue' => $revenue,
            'ctr' => $impressions > 0 ? round($clicks / $impressions * 100, 2) : 0.0,
            'cpc' => $clicks > 0 ? round($spend / $clicks, 2) : 0.0,
            'drr' => $revenue > 0 ? round($spend / $revenue * 100, 2) : 0.0,
        ];

        if ($stat === null) {
            AdCampaignStat::query()->create(array_merge([
                'campaign_id' => $campaign->id,
                'date' => $row['date'],
            ], $attributes));
        } else {
            $stat->fill($attributes)->save();
        }
    }

    private function waitForReport(OzonPerformanceClient $client, string $uuid): string
    {
        $maxPolls = max(1, (int) config('ozon.sync.types.advertising.max_polls', 30));
        $interval = max(0, (int) config('ozon.sync.types.advertising.poll_interval_seconds', 2));
        $fallbackLink = '/api/client/statistics/report?UUID='.rawurlencode($uuid);

        for ($poll = 0; $poll < $maxPolls; $poll++) {
            $status = $client->statisticsStatus($uuid);
            $state = strtoupper((string) data_get($status, 'state', ''));

            if (in_array($state, ['OK', 'SUCCESS', 'DONE', 'FINISHED'], true)) {
                $link = data_get($status, 'link');

                return is_string($link) && $link !== '' ? $link : $fallbackLink;
            }

            if (in_array($state, ['ERROR', 'FAILED', 'FAIL'], true)) {
                $message = data_get($status, 'error');

                throw new OzonApiException(
                    0,
                    is_string($message) && $message !== '' ? $message : __('mypolka.ozon.reportFailed'),
                );
            }

            if ($poll < $maxPolls - 1 && $interval > 0) {
                usleep($interval * 1_000_000);
            }
        }

        throw new OzonApiException(0, __('mypolka.ozon.reportTimeout'));
    }

    private function budget(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? round(((float) $value) / 1_000_000, 2) : null;
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return CarbonImmutable::parse($value);
    }
}
