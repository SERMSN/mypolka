<?php

namespace App\Services\Cabinet;

use App\Models\AdCampaign;
use App\Models\AdCampaignStat;
use App\Models\Seller;
use App\Support\Cabinet\AdStatus;
use App\Support\Cabinet\AdType;
use App\Support\Cabinet\CabinetPeriod;
use App\Support\Cabinet\Sparkline;
use App\Support\Format;
use App\Support\Ui\BadgeVariants;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Per-seller advertising: demo fixtures and synced marketplace campaigns.
 */
class CabinetAdvertisingService
{
    /** @var array<int, list<array<string, mixed>>> */
    private array $campaigns = [];

    /** @var array<string, array<string, float|int>> */
    private array $aggregates = [];

    public function __construct(
        private readonly CabinetDataService $data,
        private readonly CabinetReadCache $cache,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function insights(Seller $seller, CabinetPeriod $period, ?string $marketplace = null): array
    {
        $campaigns = $this->filteredCampaigns($seller, $marketplace);
        [$from, $to] = $period->range();
        $totalSpend = 0.0;
        $totalRevenue = 0.0;
        $rows = [];

        foreach ($campaigns as $campaign) {
            $aggregate = $this->aggregate($seller, $campaign, $from, $to);
            $totalSpend += (float) $aggregate['spend'];
            $totalRevenue += (float) $aggregate['revenue'];
            $rows[] = ['campaign' => $campaign, 'aggregate' => $aggregate];
        }

        $totalDrr = $totalRevenue > 0 ? round($totalSpend / $totalRevenue * 100, 1) : 0.0;
        $active = count(array_filter(
            $campaigns,
            fn (array $campaign): bool => $campaign['status'] === AdStatus::Active->value,
        ));

        usort($rows, fn (array $a, array $b): int => $b['aggregate']['spend'] <=> $a['aggregate']['spend']);

        $top = array_map(fn (array $row): array => $this->topCampaign($row['campaign'], $row['aggregate']), array_slice($rows, 0, 3));
        $notice = $this->data->realMarketplaces($seller) !== [] && $campaigns === []
            ? __('mypolka.cabinet.advertising.notice.empty')
            : null;

        return [
            'cards' => [
                [
                    'key' => 'spend',
                    'icon' => 'megaphone',
                    'label' => __('mypolka.cabinet.advertising.cards.spend'),
                    'value' => Format::currency($totalSpend),
                    'hint' => __('mypolka.cabinet.advertising.cards.spend_hint'),
                    'tone' => null,
                ],
                [
                    'key' => 'revenue',
                    'icon' => 'bar-chart',
                    'label' => __('mypolka.cabinet.advertising.cards.revenue'),
                    'value' => Format::currency($totalRevenue),
                    'hint' => __('mypolka.cabinet.advertising.cards.revenue_hint'),
                    'tone' => null,
                ],
                [
                    'key' => 'drr',
                    'icon' => 'percent',
                    'label' => __('mypolka.cabinet.advertising.cards.drr'),
                    'value' => Format::percent($totalDrr),
                    'hint' => __('mypolka.cabinet.advertising.cards.drr_hint'),
                    'tone' => $this->tone($totalDrr),
                ],
                [
                    'key' => 'active_campaigns',
                    'icon' => 'target',
                    'label' => __('mypolka.cabinet.advertising.cards.active_campaigns'),
                    'value' => Format::number($active),
                    'hint' => __('mypolka.cabinet.advertising.cards.active_campaigns_hint'),
                    'tone' => null,
                ],
            ],
            'top_campaigns' => $top,
            'notice' => $notice,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function rows(Seller $seller, CabinetPeriod $period, ?string $marketplace = null): array
    {
        return $this->cache->rememberPeriodRows(
            'advertising_rows',
            $seller,
            $period,
            $marketplace,
            function () use ($seller, $period, $marketplace): array {
                [$from, $to] = $period->range();

                return array_map(
                    fn (array $campaign): array => $this->present($campaign, $this->aggregate($seller, $campaign, $from, $to)),
                    $this->filteredCampaigns($seller, $marketplace),
                );
            },
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function detail(Seller $seller, string $campaignId, CabinetPeriod $period): ?array
    {
        $campaign = collect($this->campaigns($seller))->firstWhere('id', $campaignId);

        if ($campaign === null) {
            return null;
        }

        [$from, $to] = $period->range();
        $aggregate = $this->aggregate($seller, $campaign, $from, $to);
        $isReal = $this->usesRealCampaign($seller, $campaign);
        $realStats = $isReal ? $this->realDailyStats($campaign, $from, $to) : [];
        $labels = [];
        $spend = [];
        $revenue = [];
        $cursor = $from->startOfDay();
        $last = $to->startOfDay();

        while ($cursor->lte($last)) {
            $stat = $isReal
                ? ($realStats[$cursor->toDateString()] ?? $this->emptyStat())
                : $this->dailyStat($campaign, $cursor);
            $labels[] = Format::dayMonth($cursor);
            $spend[] = $stat['spend'];
            $revenue[] = $stat['revenue'];
            $cursor = $cursor->addDay();
        }

        return array_merge($this->present($campaign, $aggregate), [
            'period_label' => $period->label(),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'chart' => [
                'spend' => Sparkline::paths($spend),
                'revenue' => Sparkline::paths($revenue),
            ],
            'daily' => [
                'labels' => $labels,
                'spend' => $spend,
                'revenue' => $revenue,
            ],
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function campaigns(Seller $seller): array
    {
        if (isset($this->campaigns[$seller->id])) {
            return $this->campaigns[$seller->id];
        }

        if ($this->data->realMarketplaces($seller) !== []) {
            return $this->campaigns[$seller->id] = $this->realCampaigns($seller);
        }

        if (! $seller->usesDemoData()) {
            return $this->campaigns[$seller->id] = [];
        }

        $accounts = $this->data->accounts($seller);
        $counts = [];
        $shortLabels = [];

        foreach ($accounts as $account) {
            $counts[$account['marketplace']] = ($counts[$account['marketplace']] ?? 0) + 1;
            $config = config('marketplaces.'.$account['marketplace']);
            $shortLabels[$account['marketplace']] = __($config['short_label'] ?? $config['label']);
        }

        $campaigns = [];

        foreach ($accounts as $account) {
            foreach (AdType::demoCases() as $type) {
                $id = $account['id'].'-'.$type->value;
                $seed = (int) crc32('ad-campaign|'.$seller->id.'|'.$id);
                $accountNumber = (int) substr($account['id'], strrpos($account['id'], '-') + 1);
                $accountLabel = $shortLabels[$account['marketplace']]
                    .($counts[$account['marketplace']] > 1 ? ' #'.$accountNumber : '');
                $status = $seed % 6 === 0 ? AdStatus::Paused : AdStatus::Active;

                $campaigns[] = [
                    'id' => $id,
                    'name' => $accountLabel.' · '.$type->label(),
                    'account_id' => $account['id'],
                    'account_name' => $account['name'],
                    'marketplace' => $account['marketplace'],
                    'type' => $type->value,
                    'status' => $status->value,
                    'daily_budget' => 1500 + (($seed % 6) * 500),
                    'base_clicks' => match ($type) {
                        AdType::Search => 42 + ($seed % 34),
                        AdType::Auto => 58 + ($seed % 42),
                        AdType::Banner => 22 + ($seed % 24),
                    },
                    'cpc' => match ($type) {
                        AdType::Search => 24 + ($seed % 18),
                        AdType::Auto => 16 + ($seed % 11),
                        AdType::Banner => 9 + ($seed % 7),
                    },
                    'ctr' => match ($type) {
                        AdType::Search => 0.028 + (($seed % 15) / 1000),
                        AdType::Auto => 0.021 + (($seed % 15) / 1000),
                        AdType::Banner => 0.014 + (($seed % 10) / 1000),
                    },
                    'target_drr' => match ($type) {
                        AdType::Search => 21 + ($seed % 14),
                        AdType::Auto => 12 + ($seed % 12),
                        AdType::Banner => 27 + ($seed % 16),
                    },
                    'aov' => match ($type) {
                        AdType::Search => 1100 + ($seed % 900),
                        AdType::Auto => 900 + ($seed % 700),
                        AdType::Banner => 700 + ($seed % 500),
                    },
                    'seed' => $seed,
                ];
            }
        }

        return $this->campaigns[$seller->id] = $campaigns;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function realCampaigns(Seller $seller): array
    {
        $marketplaces = $this->data->realMarketplaces($seller);
        $stores = Seller::query()
            ->whereIn('id', $this->data->realStoreIds($seller))
            ->get()
            ->keyBy('id');

        return AdCampaign::query()
            ->whereIn('seller_id', $this->data->realStoreIds($seller))
            ->whereIn('marketplace', $marketplaces)
            ->orderBy('name')
            ->get()
            ->map(function (AdCampaign $campaign) use ($stores, $seller, $marketplaces): array {
                $marketplace = in_array($campaign->marketplace, $marketplaces, true)
                    ? $campaign->marketplace
                    : $marketplaces[0];
                $config = config('marketplaces.'.$marketplace);
                $label = __($config['short_label'] ?? $config['label']);
                $store = $stores->get($campaign->seller_id);
                $storeName = $store !== null
                    ? $store->store_name.' · '.$label
                    : $seller->store_name.' · '.$label;

                return [
                    'id' => $campaign->external_campaign_id,
                    'db_id' => $campaign->getKey(),
                    'name' => $campaign->name,
                    'seller_id' => (int) $campaign->seller_id,
                    'account_id' => $marketplace.'-'.$campaign->seller_id,
                    'account_name' => $storeName,
                    'marketplace' => $marketplace,
                    'type' => $campaign->type,
                    'status' => $campaign->status,
                    'daily_budget' => $campaign->daily_budget !== null ? (float) $campaign->daily_budget : 0.0,
                    'budget' => $campaign->budget !== null ? (float) $campaign->budget : null,
                    'payment_type' => $campaign->payment_type,
                    'raw_type' => $campaign->raw_type,
                    'raw_status' => $campaign->raw_status,
                    'starts_at' => $campaign->starts_at,
                    'ends_at' => $campaign->ends_at,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $campaign
     */
    private function usesRealCampaign(Seller $seller, array $campaign): bool
    {
        $marketplace = $campaign['marketplace'] ?? null;

        return $marketplace !== null
            && in_array($marketplace, $this->data->realMarketplaces($seller), true);
    }

    /**
     * @param  array<string, mixed>  $campaign
     * @return array<string, array{impressions: int, clicks: int, spend: float, revenue: float, orders: int}>
     */
    private function realDailyStats(array $campaign, CarbonInterface $start, CarbonInterface $end): array
    {
        $stats = [];

        AdCampaignStat::query()
            ->where('campaign_id', $campaign['db_id'])
            ->where('marketplace', $campaign['marketplace'])
            ->whereDate('date', '>=', $start->toDateString())
            ->whereDate('date', '<=', $end->toDateString())
            ->get()
            ->each(function (AdCampaignStat $stat) use (&$stats): void {
                $stats[$stat->date->toDateString()] = [
                    'impressions' => (int) $stat->impressions,
                    'clicks' => (int) $stat->clicks,
                    'spend' => (float) $stat->spend,
                    'revenue' => (float) $stat->revenue,
                    'orders' => (int) $stat->orders,
                ];
            });

        return $stats;
    }

    /**
     * @return array{impressions: int, clicks: int, spend: float, revenue: float, orders: int}
     */
    private function emptyStat(): array
    {
        return [
            'impressions' => 0,
            'clicks' => 0,
            'spend' => 0.0,
            'revenue' => 0.0,
            'orders' => 0,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function filteredCampaigns(Seller $seller, ?string $marketplace): array
    {
        return array_values(array_filter(
            $this->campaigns($seller),
            fn (array $campaign): bool => $marketplace === null || $campaign['marketplace'] === $marketplace,
        ));
    }

    /**
     * @param  array<string, mixed>  $campaign
     * @return array{impressions: int, clicks: int, spend: float, revenue: float, orders: int, drr: float, ctr: float, cpc: float}
     */
    private function aggregate(Seller $seller, array $campaign, CarbonInterface $start, CarbonInterface $end): array
    {
        $cacheKey = implode('|', [
            $seller->id,
            $campaign['id'],
            $start->toDateString(),
            $end->toDateString(),
        ]);

        if (isset($this->aggregates[$cacheKey])) {
            return $this->aggregates[$cacheKey];
        }

        if ($this->usesRealCampaign($seller, $campaign)) {
            $rows = AdCampaignStat::query()
                ->where('campaign_id', $campaign['db_id'])
                ->where('marketplace', $campaign['marketplace'])
                ->whereDate('date', '>=', $start->toDateString())
                ->whereDate('date', '<=', $end->toDateString())
                ->get(['impressions', 'clicks', 'spend', 'orders', 'revenue']);
            $spend = round((float) $rows->sum('spend'), 2);
            $revenue = round((float) $rows->sum('revenue'), 2);
            $clicks = (int) $rows->sum('clicks');
            $impressions = (int) $rows->sum('impressions');

            return $this->aggregates[$cacheKey] = [
                'impressions' => $impressions,
                'clicks' => $clicks,
                'spend' => $spend,
                'revenue' => $revenue,
                'orders' => (int) $rows->sum('orders'),
                'drr' => $revenue > 0 ? round($spend / $revenue * 100, 1) : 0.0,
                'ctr' => $impressions > 0 ? round($clicks / $impressions * 100, 1) : 0.0,
                'cpc' => $clicks > 0 ? round($spend / $clicks, 2) : 0.0,
            ];
        }

        $totals = [
            'impressions' => 0,
            'clicks' => 0,
            'spend' => 0.0,
            'revenue' => 0.0,
            'orders' => 0,
        ];
        $cursor = $start->startOfDay();
        $last = $end->startOfDay();

        while ($cursor->lte($last)) {
            $stat = $this->dailyStat($campaign, $cursor);

            foreach ($totals as $key => $value) {
                $totals[$key] = $value + $stat[$key];
            }

            $cursor = $cursor->addDay();
        }

        $spend = round($totals['spend'], 2);
        $revenue = round($totals['revenue'], 2);
        $clicks = (int) $totals['clicks'];
        $impressions = (int) $totals['impressions'];

        return $this->aggregates[$cacheKey] = [
            'impressions' => $impressions,
            'clicks' => $clicks,
            'spend' => $spend,
            'revenue' => $revenue,
            'orders' => (int) $totals['orders'],
            'drr' => $revenue > 0 ? round($spend / $revenue * 100, 1) : 0.0,
            'ctr' => $impressions > 0 ? round($clicks / $impressions * 100, 1) : 0.0,
            'cpc' => $clicks > 0 ? round($spend / $clicks, 2) : 0.0,
        ];
    }

    /**
     * @param  array<string, mixed>  $campaign
     * @return array{impressions: int, clicks: int, spend: float, revenue: float, orders: int}
     */
    private function dailyStat(array $campaign, CarbonInterface $date): array
    {
        $seed = (int) $campaign['seed'];
        $dayIndex = intdiv(CarbonImmutable::parse($date->toDateString(), 'UTC')->getTimestamp(), 86400);
        $wave = 1
            + (0.26 * sin(($dayIndex + ($seed % 97)) / 4.3))
            + (0.10 * sin(($dayIndex + ($seed % 29)) / 1.7));
        $clicks = max(1, (int) round($campaign['base_clicks'] * max(0.3, $wave)));
        $spend = round($clicks * $campaign['cpc'], 2);
        $revenueWave = 1 + (0.10 * sin(($dayIndex + ($seed % 53)) / 5.7 + 0.8));
        $revenue = round(($spend / ($campaign['target_drr'] / 100)) * $revenueWave, 2);
        $orders = max(1, (int) round($revenue / $campaign['aov']));
        $impressions = max(1, (int) round($clicks / max(0.005, $campaign['ctr'])));

        return [
            'impressions' => $impressions,
            'clicks' => $clicks,
            'spend' => $spend,
            'revenue' => $revenue,
            'orders' => $orders,
        ];
    }

    /**
     * @param  array<string, mixed>  $campaign
     * @param  array<string, float|int>  $aggregate
     * @return array<string, mixed>
     */
    private function present(array $campaign, array $aggregate): array
    {
        $type = AdType::from($campaign['type']);
        $status = AdStatus::from($campaign['status']);
        $drr = (float) $aggregate['drr'];

        return [
            'id' => $campaign['id'],
            'name' => $campaign['name'],
            'account_name' => $campaign['account_name'],
            'marketplace' => $this->data->marketplace($campaign['marketplace']),
            'type' => [
                'key' => $type->value,
                'label' => $type->label(),
            ],
            'status' => [
                'key' => $status->value,
                'label' => $status->label(),
                'badge_class' => BadgeVariants::classes('light', $status->badgeColor(), 'sm'),
            ],
            'daily_budget' => Format::currency($campaign['daily_budget']),
            'daily_budget_raw' => $campaign['daily_budget'],
            'budget' => isset($campaign['budget']) && $campaign['budget'] !== null
                ? Format::currency($campaign['budget'])
                : null,
            'budget_raw' => $campaign['budget'] ?? null,
            'payment_type' => $campaign['payment_type'] ?? null,
            'raw_type' => $campaign['raw_type'] ?? null,
            'raw_status' => $campaign['raw_status'] ?? null,
            'spend' => Format::currency($aggregate['spend']),
            'spend_raw' => $aggregate['spend'],
            'revenue' => Format::currency($aggregate['revenue']),
            'revenue_raw' => $aggregate['revenue'],
            'drr' => Format::percent($drr),
            'drr_raw' => $drr,
            'drr_tone' => $this->tone($drr),
            'drr_color' => $this->toneColor($drr),
            'ctr' => Format::percent($aggregate['ctr']),
            'ctr_raw' => $aggregate['ctr'],
            'cpc' => Format::currency($aggregate['cpc']),
            'cpc_raw' => $aggregate['cpc'],
            'orders' => Format::number($aggregate['orders']),
            'orders_raw' => $aggregate['orders'],
        ];
    }

    /**
     * @param  array<string, mixed>  $campaign
     * @param  array<string, float|int>  $aggregate
     * @return array<string, mixed>
     */
    private function topCampaign(array $campaign, array $aggregate): array
    {
        $presented = $this->present($campaign, $aggregate);
        $drr = (float) $presented['drr_raw'];

        return [
            'id' => $presented['id'],
            'name' => $presented['name'],
            'account_name' => $presented['account_name'],
            'marketplace' => $presented['marketplace'],
            'spend' => $presented['spend'],
            'spend_raw' => $presented['spend_raw'],
            'revenue' => $presented['revenue'],
            'revenue_raw' => $presented['revenue_raw'],
            'drr' => $presented['drr'],
            'drr_raw' => $drr,
            'drr_tone' => $this->tone($drr),
            'drr_color' => $this->toneColor($drr),
            'ring_percent' => min(100, max(0, $drr)),
        ];
    }

    private function tone(float $drr): string
    {
        $critical = (float) config('cabinet.advertising.drr_threshold', 25.0);
        $warning = (float) config('cabinet.advertising.drr_warning_threshold', 15.0);

        return $drr > $critical ? 'red' : ($drr > $warning ? 'amber' : 'green');
    }

    private function toneColor(float $drr): string
    {
        return match ($this->tone($drr)) {
            'red' => '#F04438',
            'amber' => '#F79009',
            default => '#12B886',
        };
    }
}
