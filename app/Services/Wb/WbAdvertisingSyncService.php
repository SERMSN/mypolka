<?php

namespace App\Services\Wb;

use App\Models\AdCampaign;
use App\Models\AdCampaignStat;
use App\Models\Seller;
use App\Models\SyncRun;
use App\Services\Sync\SyncRecorder;
use App\Support\Cabinet\AdStatus;
use App\Support\Cabinet\AdType;
use Carbon\CarbonImmutable;

/**
 * Loads Wildberries advertising campaigns, budgets and daily statistics.
 */
class WbAdvertisingSyncService
{
    private const PAGE_SIZE = 50;

    private const BUDGET_CHUNK_SIZE = 100;

    /**
     * @return array{records: int, synced_at: string}
     */
    public function sync(Seller $store, ?SyncRecorder $recorder = null): array
    {
        if ($store->marketplace !== 'wildberries' || $store->data_source !== 'wb') {
            throw new WbApiException(0, __('mypolka.stores.syncCatalog.unsupported'));
        }

        if (blank($store->api_key)) {
            throw new WbApiException(0, __('mypolka.stores.connection.missingCredentials'));
        }

        $client = new WbClient($store, $recorder);
        $now = CarbonImmutable::now();
        $campaigns = $this->fetchCampaigns($client, $recorder);

        if ($campaigns === []) {
            return [
                'records' => 0,
                'synced_at' => $now->toDateTimeString(),
            ];
        }

        $campaignIds = array_map('intval', array_keys($campaigns));
        $budgets = $this->fetchBudgets($client, $campaignIds, $recorder);
        $models = [];
        $records = 0;

        foreach ($campaigns as $externalId => $campaign) {
            $budget = $budgets[(string) $externalId] ?? null;
            $models[(string) $externalId] = $this->upsertCampaign(
                $store,
                (string) $externalId,
                $campaign,
                $budget,
                $now,
            );
            $records++;
        }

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
        $lookback = max(1, (int) config('wb.sync.types.advertising.lookback_days', 30));
        $from = $lastRun?->finished_at !== null
            ? CarbonImmutable::instance($lastRun->finished_at)
                ->setTimezone($timezone)
                ->subDays(2)
                ->startOfDay()
            : $today->subDays($lookback - 1)->startOfDay();
        $to = $today;

        if ($from->gt($to)) {
            $from = $to;
        }

        foreach (self::reportChunks($from, $to) as [$chunkFrom, $chunkTo]) {
            $rows = $client->fullStats(
                $campaignIds,
                $chunkFrom->toDateString(),
                $chunkTo->toDateString(),
            );
            $aggregated = [];

            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $externalId = (string) ($row['advertId'] ?? '');
                $date = isset($row['date']) ? (string) $row['date'] : '';

                if ($externalId === '' || $date === '' || ! isset($models[$externalId])) {
                    continue;
                }

                $key = $externalId.'|'.$date;

                if (! isset($aggregated[$key])) {
                    $aggregated[$key] = [
                        'external_id' => $externalId,
                        'date' => $date,
                        'impressions' => 0,
                        'clicks' => 0,
                        'spend' => 0.0,
                        'orders' => 0,
                        'revenue' => 0.0,
                    ];
                }

                $aggregated[$key]['impressions'] += max(0, (int) ($row['views'] ?? 0));
                $aggregated[$key]['clicks'] += max(0, (int) ($row['clicks'] ?? 0));
                $aggregated[$key]['spend'] += max(0.0, $this->number($row['sum'] ?? null) ?? 0.0);
                $aggregated[$key]['orders'] += max(0, (int) ($row['orders'] ?? 0));
                $aggregated[$key]['revenue'] += max(0.0, $this->number($row['sumPrice'] ?? null) ?? 0.0);
            }

            foreach ($aggregated as $row) {
                $campaign = $models[$row['external_id']] ?? null;

                if ($campaign === null) {
                    continue;
                }

                $this->storeStat($store, $campaign, $row);
                $records++;
            }

            $recorder?->progress(null, $records);
        }

        return [
            'records' => $records,
            'synced_at' => $now->toDateTimeString(),
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function fetchCampaigns(WbClient $client, ?SyncRecorder $recorder): array
    {
        $campaigns = [];
        $next = 0;
        $pages = 0;

        do {
            $result = $client->adverts(self::PAGE_SIZE, $next);
            $page = $result['adverts'];
            $next = (int) $result['next'];

            foreach ($page as $campaign) {
                if (! is_array($campaign)) {
                    continue;
                }

                $externalId = (string) ($campaign['advertId'] ?? '');

                if ($externalId !== '') {
                    $campaigns[$externalId] = $campaign;
                }
            }

            $recorder?->progress($next > 0 ? (string) $next : null, count($campaigns));
            $pages++;
        } while ($next > 0 && $pages < 1000 && $page !== []);

        return $campaigns;
    }

    /**
     * @param  list<int>  $ids
     * @return array<string, array<string, mixed>>
     */
    private function fetchBudgets(WbClient $client, array $ids, ?SyncRecorder $recorder): array
    {
        $budgets = [];

        try {
            foreach (array_chunk($ids, self::BUDGET_CHUNK_SIZE) as $chunk) {
                foreach ($client->advertBudgets($chunk) as $budget) {
                    if (! is_array($budget)) {
                        continue;
                    }

                    $externalId = (string) ($budget['advertId'] ?? '');

                    if ($externalId !== '') {
                        $budgets[$externalId] = $budget;
                    }
                }
            }
        } catch (WbApiException) {
            // The client recorded the method error; campaigns are still stored.
        }

        $recorder?->progress(null, count($budgets));

        return $budgets;
    }

    /**
     * @param  array<string, mixed>  $campaign
     * @param  array<string, mixed>|null  $budget
     */
    private function upsertCampaign(
        Seller $store,
        string $externalId,
        array $campaign,
        ?array $budget,
        CarbonImmutable $now,
    ): AdCampaign {
        $placements = is_array(data_get($campaign, 'settings.placements'))
            ? array_values(array_filter(
                data_get($campaign, 'settings.placements'),
                static fn ($placement): bool => is_string($placement) && trim($placement) !== '',
            ))
            : [];
        $type = $this->mapType($campaign, $placements);
        $status = $this->mapStatus($campaign['status'] ?? null);
        $paymentType = data_get($campaign, 'settings.paymentType');
        $name = data_get($campaign, 'settings.name');
        $timestamps = is_array($campaign['timestamps'] ?? null) ? $campaign['timestamps'] : [];

        return AdCampaign::query()->updateOrCreate(
            [
                'seller_id' => $store->id,
                'marketplace' => 'wildberries',
                'external_campaign_id' => $externalId,
            ],
            [
                'name' => filled($name) ? (string) $name : $externalId,
                'type' => $type->value,
                'raw_type' => isset($campaign['type'])
                    ? (string) $campaign['type']
                    : ($placements !== [] ? implode(',', $placements) : null),
                'payment_type' => is_scalar($paymentType) ? (string) $paymentType : null,
                'status' => $status->value,
                'raw_status' => isset($campaign['status']) ? (string) $campaign['status'] : null,
                'currency' => isset($campaign['currency'])
                    ? (string) $campaign['currency']
                    : ($store->currency_code ?: 'RUB'),
                'budget' => $budget !== null ? $this->number($budget['total'] ?? null) : null,
                'daily_budget' => $this->number(
                    $campaign['dailyBudget'] ?? data_get($campaign, 'settings.dailyBudget'),
                ),
                'starts_at' => $this->date($timestamps['started'] ?? $timestamps['created'] ?? null),
                'ends_at' => $this->date($timestamps['ended'] ?? null),
                'placement' => $placements !== [] ? implode(',', $placements) : null,
                'product_autopilot_strategy' => is_scalar(data_get($campaign, 'settings.strategy'))
                    ? (string) data_get($campaign, 'settings.strategy')
                    : null,
                'raw_payload' => $campaign,
                'synced_at' => $now,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $campaign
     * @param  list<string>  $placements
     */
    private function mapType(array $campaign, array $placements): AdType
    {
        $placement = strtolower((string) ($placements[0] ?? ''));

        $type = match ($placement) {
            'search' => AdType::Search,
            'recommendations', 'recommendation' => AdType::Banner,
            'combined' => AdType::Auto,
            default => null,
        };

        if ($type !== null) {
            return $type;
        }

        if (isset($campaign['type']) && is_numeric($campaign['type'])) {
            return match ((int) $campaign['type']) {
                8 => AdType::Auto,
                9 => AdType::Search,
                default => AdType::Other,
            };
        }

        return AdType::Other;
    }

    private function mapStatus(mixed $status): AdStatus
    {
        if (! is_numeric($status)) {
            return AdStatus::Inactive;
        }

        return match ((int) $status) {
            9 => AdStatus::Active,
            11 => AdStatus::Paused,
            7, -1 => AdStatus::Archived,
            8 => AdStatus::Stopped,
            default => AdStatus::Inactive,
        };
    }

    /**
     * @param  array{external_id: string, date: string, impressions: int, clicks: int, spend: float, orders: int, revenue: float}  $row
     */
    private function storeStat(Seller $store, AdCampaign $campaign, array $row): void
    {
        $impressions = max(0, (int) $row['impressions']);
        $clicks = max(0, (int) $row['clicks']);
        $spend = round(max(0.0, (float) $row['spend']), 2);
        $orders = max(0, (int) $row['orders']);
        $revenue = round(max(0.0, (float) $row['revenue']), 2);

        AdCampaignStat::query()->updateOrCreate(
            [
                'campaign_id' => $campaign->getKey(),
                'date' => $row['date'],
            ],
            [
                'seller_id' => $store->id,
                'marketplace' => 'wildberries',
                'impressions' => $impressions,
                'clicks' => $clicks,
                'spend' => $spend,
                'orders' => $orders,
                'revenue' => $revenue,
                'ctr' => $impressions > 0 ? round($clicks / $impressions * 100, 2) : 0.0,
                'cpc' => $clicks > 0 ? round($spend / $clicks, 2) : 0.0,
                'drr' => $revenue > 0 ? round($spend / $revenue * 100, 2) : 0.0,
            ],
        );
    }

    /**
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private static function reportChunks(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $start = $from->startOfDay();
        $end = $to->startOfDay();
        $maxDays = max(1, (int) config('wb.sync.types.advertising.max_period_days', 31));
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

    private function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return CarbonImmutable::parse($value);
    }

    private function number(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (float) $value : null;
    }
}
