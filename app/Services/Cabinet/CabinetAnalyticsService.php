<?php

namespace App\Services\Cabinet;

use App\Models\AdCampaignStat;
use App\Models\Order;
use App\Models\ProductStockSnapshot;
use App\Models\Seller;
use App\Support\Cabinet\CabinetPeriod;
use App\Support\Cabinet\ProductStatus;
use App\Support\Cabinet\Sparkline;
use App\Support\Format;
use App\Support\Ui\BadgeVariants;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Period-aware analytics over the seller's orders and catalog.
 */
class CabinetAnalyticsService
{
    private const CATEGORY_COLORS = [
        '#465FFF',
        '#12B886',
        '#F0A028',
        '#CB11AB',
        '#2FA8D8',
        '#A8ADB5',
        '#7C3AED',
        '#E0665F',
    ];

    /** @var array<string, array<string, mixed>> */
    private array $aggregateCache = [];

    /** @var array<string, array<string, array{units: int, revenue: float}>> */
    private array $salesCache = [];

    public function __construct(
        private readonly CabinetDataService $data,
        private readonly CabinetReadCache $readCache,
    ) {}

    public function adsRate(): float
    {
        return (float) config('cabinet.analytics.ads_rate', 0.074);
    }

    public function storageRate(): float
    {
        return (float) config('cabinet.analytics.storage_rate', 0.01);
    }

    public function taxRate(): float
    {
        return (float) config('cabinet.analytics.tax_rate', 0.06);
    }

    public function usesActualAdvertising(Seller $seller, ?string $marketplace = null): bool
    {
        $marketplaces = $this->data->realMarketplaces($seller);

        return $marketplaces !== []
            && ($marketplace === null || in_array($marketplace, $marketplaces, true));
    }

    public function adSpend(
        Seller $seller,
        CarbonInterface $start,
        CarbonInterface $end,
        ?string $marketplace = null,
    ): float {
        if (! $this->usesActualAdvertising($seller, $marketplace)) {
            return 0.0;
        }

        $marketplaces = $marketplace !== null
            ? [$marketplace]
            : $this->data->realMarketplaces($seller);

        return round((float) AdCampaignStat::query()
            ->whereIn('seller_id', $this->data->realStoreIds($seller))
            ->whereIn('marketplace', $marketplaces)
            ->whereDate('date', '>=', $start->toDateString())
            ->whereDate('date', '<=', $end->toDateString())
            ->sum('spend'), 2);
    }

    /**
     * @return array<string, float>
     */
    public function dailyAdSpend(
        Seller $seller,
        CarbonInterface $start,
        CarbonInterface $end,
        ?string $marketplace = null,
    ): array {
        if (! $this->usesActualAdvertising($seller, $marketplace)) {
            return [];
        }

        $marketplaces = $marketplace !== null
            ? [$marketplace]
            : $this->data->realMarketplaces($seller);
        $daily = [];

        AdCampaignStat::query()
            ->whereIn('seller_id', $this->data->realStoreIds($seller))
            ->whereIn('marketplace', $marketplaces)
            ->whereDate('date', '>=', $start->toDateString())
            ->whereDate('date', '<=', $end->toDateString())
            ->get(['date', 'spend'])
            ->each(function (AdCampaignStat $stat) use (&$daily): void {
                $date = $stat->date->toDateString();
                $daily[$date] = ($daily[$date] ?? 0.0) + (float) $stat->spend;
            });

        return $daily;
    }

    /**
     * @return array<string, mixed>
     */
    public function comparison(Seller $seller, CabinetPeriod $period, ?string $marketplace): array
    {
        $now = now();
        [$from, $to] = $period->range($now);
        [$previousFrom, $previousTo] = $period->previousRange($now);

        return [
            'from' => $from,
            'to' => $to,
            'previous_from' => $previousFrom,
            'previous_to' => $previousTo,
            'current' => $this->aggregate($seller, $from, $to, $marketplace),
            'previous' => $this->aggregate($seller, $previousFrom, $previousTo, $marketplace),
        ];
    }

    /**
     * @return array{totals: array<string, float|int>, daily: array<string, array<string, float|int>>, hourly: array<string, array<string, float|int>>, days: int}
     */
    public function aggregate(Seller $seller, CarbonInterface $start, CarbonInterface $end, ?string $marketplace = null): array
    {
        $marketplace = $this->normalizedMarketplace($seller, $marketplace);

        $cacheKey = implode('|', [
            $seller->id,
            $start->getTimestamp(),
            $end->getTimestamp(),
            $marketplace ?? 'all',
        ]);

        if (isset($this->aggregateCache[$cacheKey])) {
            return $this->aggregateCache[$cacheKey];
        }

        $result = $this->readCache->rememberAggregate(
            $seller,
            $start,
            $end,
            $marketplace,
            function () use ($seller, $start, $end, $marketplace): array {
                $catalog = $this->data->catalog($seller);
                $daily = [];
                $hourly = [];
                $buildHourly = $start->toDateString() === $end->toDateString();
                $allUnits = 0;
                $returnedUnits = 0;

                foreach ($this->data->ordersBetween($seller, $start, $end) as $order) {
                    if ($order->ordered_at->lt($start) || $order->ordered_at->gt($end)) {
                        continue;
                    }

                    if ($marketplace !== null && $order->marketplace !== $marketplace) {
                        continue;
                    }

                    $units = (int) $order->items_count;
                    $allUnits += $units;

                    if ($order->status === 'returned') {
                        $returnedUnits += $units;
                    }

                    if (! in_array($order->status, Order::BILLABLE_STATUSES, true)) {
                        continue;
                    }

                    $date = $order->ordered_at->toDateString();
                    $bucket = $daily[$date] ?? $this->emptyBucket();
                    $revenue = (float) $order->total;
                    $commission = round($revenue * $this->data->commissionRate($order->marketplace), 2);
                    $logistics = $this->data->logisticsCost($order->marketplace);

                    $bucket['revenue'] += $revenue;
                    $bucket['orders']++;
                    $bucket['units'] += $units;
                    $bucket['commission'] += $commission;
                    $bucket['logistics'] += $logistics;
                    $orderCogs = 0.0;

                    foreach ($order->items as $item) {
                        $listingId = $order->marketplace.':'.($item->sku ?? '');
                        $fallback = $catalog[$listingId]['cost'] ?? null;
                        $cost = $item->sku
                            ? $this->data->costAt($seller, (string) $item->sku, $order->ordered_at, $fallback)
                            : $fallback;
                        $orderCogs += (float) ($cost ?? 0) * (int) $item->quantity;
                    }

                    $bucket['cogs'] += $orderCogs;
                    $daily[$date] = $bucket;

                    if ($buildHourly) {
                        $hourKey = $order->ordered_at->format('Y-m-d H');
                        $hourBucket = $hourly[$hourKey] ?? $this->emptyBucket();
                        $hourBucket['revenue'] += $revenue;
                        $hourBucket['orders']++;
                        $hourBucket['units'] += $units;
                        $hourBucket['commission'] += $commission;
                        $hourBucket['logistics'] += $logistics;
                        $hourBucket['cogs'] += $orderCogs;
                        $hourly[$hourKey] = $hourBucket;
                    }
                }

                $useActualAds = $this->usesActualAdvertising($seller, $marketplace);
                $dailyAds = $useActualAds ? $this->dailyAdSpend($seller, $start, $end, $marketplace) : [];

                if ($useActualAds) {
                    foreach (array_keys($dailyAds) as $date) {
                        $daily[$date] ??= $this->emptyBucket();
                    }
                }

                foreach ($daily as $date => $bucket) {
                    $daily[$date] = $this->finalizeBucket(
                        $bucket,
                        $useActualAds ? ($dailyAds[$date] ?? 0.0) : null,
                    );
                }

                if ($buildHourly) {
                    $finalizedHourly = [];

                    foreach ($hourly as $hourKey => $bucket) {
                        $date = substr($hourKey, 0, 10);
                        $ads = null;

                        if ($useActualAds) {
                            $dayAds = (float) ($dailyAds[$date] ?? 0.0);
                            $dayRevenue = (float) ($daily[$date]['revenue'] ?? 0.0);
                            $ads = $dayRevenue > 0.0
                                ? $dayAds * ((float) $bucket['revenue'] / $dayRevenue)
                                : 0.0;
                        }

                        $finalizedHourly[$hourKey] = $this->finalizeBucket(
                            $bucket,
                            $useActualAds ? $ads : null,
                        );
                    }

                    if ($useActualAds) {
                        $datesWithHours = array_values(array_unique(array_map(
                            fn (string $key): string => substr($key, 0, 10),
                            array_keys($finalizedHourly),
                        )));

                        foreach ($dailyAds as $date => $dayAds) {
                            $dayAds = (float) $dayAds;

                            if ($dayAds <= 0.0 || in_array($date, $datesWithHours, true)) {
                                continue;
                            }

                            $finalizedHourly[$date.' 00'] = $this->finalizeBucket(
                                $this->emptyBucket(),
                                $dayAds,
                            );
                        }

                        foreach ($datesWithHours as $date) {
                            $dayAds = (float) ($dailyAds[$date] ?? 0.0);
                            $dayRevenue = (float) ($daily[$date]['revenue'] ?? 0.0);

                            if ($dayAds <= 0.0 || $dayRevenue > 0.0) {
                                continue;
                            }

                            $firstKey = null;

                            foreach (array_keys($finalizedHourly) as $key) {
                                if (str_starts_with($key, $date.' ')) {
                                    $firstKey = $key;
                                    break;
                                }
                            }

                            if ($firstKey !== null) {
                                $finalizedHourly[$firstKey] = $this->finalizeBucket(
                                    $hourly[$firstKey] ?? $this->emptyBucket(),
                                    $dayAds,
                                );
                            }
                        }
                    }

                    $hourly = $finalizedHourly;
                }

                $totals = [
                    'revenue' => 0.0,
                    'orders' => 0,
                    'units' => 0,
                    'cogs' => 0.0,
                    'commission' => 0.0,
                    'logistics' => 0.0,
                    'storage' => 0.0,
                    'ads' => 0.0,
                    'tax' => 0.0,
                    'net_profit' => 0.0,
                ];

                foreach ($daily as $bucket) {
                    foreach ($totals as $key => $value) {
                        $totals[$key] += $bucket[$key] ?? 0;
                    }
                }

                $totals['orders'] = (int) $totals['orders'];
                $totals['units'] = (int) $totals['units'];
                $totals['average'] = $totals['orders'] > 0 ? $totals['revenue'] / $totals['orders'] : 0.0;
                $totals['margin'] = $totals['revenue'] > 0 ? round($totals['net_profit'] / $totals['revenue'] * 100, 1) : 0.0;
                $totals['drr'] = $totals['revenue'] > 0 ? round($totals['ads'] / $totals['revenue'] * 100, 1) : 0.0;
                $totals['buyout'] = $allUnits > 0 ? round(($allUnits - $returnedUnits) / $allUnits * 100, 1) : 0.0;
                $totals['revenue'] = round($totals['revenue'], 2);
                $totals['net_profit'] = round($totals['net_profit'], 2);

                return [
                    'totals' => $totals,
                    'daily' => $daily,
                    'hourly' => $hourly,
                    'days' => (int) $start->diffInDays($end->startOfDay()) + 1,
                ];
            },
        );

        return $this->aggregateCache[$cacheKey] = $result;
    }

    /**
     * @return array<string, array{units: int, revenue: float}>
     */
    public function listingSales(Seller $seller, CarbonInterface $start, CarbonInterface $end, ?string $marketplace = null): array
    {
        $marketplace = $this->normalizedMarketplace($seller, $marketplace);

        $cacheKey = implode('|', [
            $seller->id,
            $start->getTimestamp(),
            $end->getTimestamp(),
            $marketplace ?? 'all',
        ]);

        if (isset($this->salesCache[$cacheKey])) {
            return $this->salesCache[$cacheKey];
        }

        $sales = $this->readCache->rememberListingSales(
            $seller,
            $start,
            $end,
            $marketplace,
            function () use ($seller, $start, $end, $marketplace): array {
                $sales = [];

                foreach ($this->data->ordersBetween($seller, $start, $end) as $order) {
                    if ($order->ordered_at->lt($start) || $order->ordered_at->gt($end)) {
                        continue;
                    }

                    if ($marketplace !== null && $order->marketplace !== $marketplace) {
                        continue;
                    }

                    if (! in_array($order->status, Order::BILLABLE_STATUSES, true)) {
                        continue;
                    }

                    foreach ($order->items as $item) {
                        if (! $item->sku) {
                            continue;
                        }

                        $listingId = $order->marketplace.':'.$item->sku;
                        $sales[$listingId] ??= ['units' => 0, 'revenue' => 0.0];
                        $sales[$listingId]['units'] += (int) $item->quantity;
                        $sales[$listingId]['revenue'] += (float) $item->price * (int) $item->quantity;
                    }
                }

                foreach ($sales as &$row) {
                    $row['revenue'] = round($row['revenue'], 2);
                }
                unset($row);

                return $sales;
            },
        );

        return $this->salesCache[$cacheKey] = $sales;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function channelBreakdown(Seller $seller, CarbonInterface $start, CarbonInterface $end, ?string $marketplace = null): array
    {
        $channels = [];
        $totalRevenue = 0.0;
        $accountMarketplaces = array_values(array_unique(array_column(
            $this->data->accounts($seller),
            'marketplace',
        )));
        $keys = $accountMarketplaces !== []
            ? $accountMarketplaces
            : $this->data->marketplaceKeys($seller);
        $singleMarketplace = count($keys) === 1 ? $keys[0] : null;
        $singleMarketplaceScope = $singleMarketplace !== null
            && ! $seller->orderQuery()
                ->whereBetween('ordered_at', [$start, $end])
                ->where('marketplace', '!=', $singleMarketplace)
                ->exists();

        foreach ($keys as $key) {
            if ($marketplace !== null && $key !== $marketplace) {
                continue;
            }

            if (! $seller->orderQuery()
                ->where('marketplace', $key)
                ->whereBetween('ordered_at', [$start, $end])
                ->exists()) {
                continue;
            }

            $totals = $this->aggregate(
                $seller,
                $start,
                $end,
                $singleMarketplaceScope ? null : $key,
            )['totals'];

            if ($totals['revenue'] <= 0) {
                continue;
            }

            $config = config('marketplaces.'.$key);
            $channels[] = [
                'code' => $key,
                'label' => __($config['label']),
                'short_label' => __($config['short_label'] ?? $config['label']),
                'dot_class' => $config['dot_class'],
                'color' => $config['color'],
                'revenue' => $totals['revenue'],
                'profit' => $totals['net_profit'],
            ];
            $totalRevenue += $totals['revenue'];
        }

        usort($channels, fn (array $a, array $b): int => $b['revenue'] <=> $a['revenue']);

        foreach ($channels as &$channel) {
            $channel['percent'] = $totalRevenue > 0
                ? round($channel['revenue'] / $totalRevenue * 100, 1)
                : 0.0;
        }
        unset($channel);

        return $channels;
    }

    /**
     * @return array{rows: list<array<string, mixed>>, accounts_count: int}
     */
    public function accountBreakdown(Seller $seller, CarbonInterface $start, CarbonInterface $end, ?string $marketplace = null): array
    {
        if ($seller->isAggregate() && $this->data->realMarketplaces($seller) !== []) {
            $rows = [];
            $totalRevenue = 0.0;

            foreach (Seller::query()
                ->whereIn('id', $this->data->realStoreIds($seller))
                ->orderBy('id')
                ->get() as $store) {
                $storeMarketplace = $this->data->realMarketplace($store);

                if ($storeMarketplace === null) {
                    continue;
                }

                if ($marketplace !== null && $marketplace !== $storeMarketplace) {
                    continue;
                }

                $config = config('marketplaces.'.$storeMarketplace);
                $label = __($config['short_label'] ?? $config['label']);
                $totals = $this->aggregate($store, $start, $end, $storeMarketplace)['totals'];
                $revenue = round((float) $totals['revenue'], 2);
                $profit = round((float) $totals['net_profit'], 2);
                $totalRevenue += $revenue;

                $rows[] = [
                    'id' => $storeMarketplace.'-'.$store->id,
                    'name' => $store->store_name.' · '.$label,
                    'code' => $storeMarketplace,
                    'dot_class' => $config['dot_class'],
                    'revenue' => $revenue,
                    'profit' => $profit,
                    'margin' => $revenue > 0 ? round($profit / $revenue * 100, 1) : 0.0,
                ];
            }

            usort($rows, fn (array $a, array $b): int => $b['revenue'] <=> $a['revenue']);

            foreach ($rows as &$row) {
                $row['share'] = $totalRevenue > 0 ? round($row['revenue'] / $totalRevenue * 100, 1) : 0.0;
            }
            unset($row);

            return ['rows' => $rows, 'accounts_count' => count($rows)];
        }

        $totalsByMarketplace = [];

        foreach ($this->data->marketplaceKeys($seller) as $key) {
            if ($marketplace !== null && $key !== $marketplace) {
                continue;
            }

            $totalsByMarketplace[$key] = $this->aggregate($seller, $start, $end, $key)['totals'];
        }

        $rows = [];
        $totalRevenue = 0.0;

        foreach ($this->data->accounts($seller) as $account) {
            if ($marketplace !== null && $account['marketplace'] !== $marketplace) {
                continue;
            }

            $totals = $totalsByMarketplace[$account['marketplace']] ?? null;

            if ($totals === null) {
                continue;
            }

            $config = config('marketplaces.'.$account['marketplace']);
            $revenue = round($totals['revenue'] * $account['weight'], 2);
            $profit = round($totals['net_profit'] * $account['weight'], 2);
            $totalRevenue += $revenue;

            $rows[] = [
                'id' => $account['id'],
                'name' => $account['name'],
                'code' => $account['marketplace'],
                'dot_class' => $config['dot_class'],
                'revenue' => $revenue,
                'profit' => $profit,
                'margin' => $revenue > 0 ? round($profit / $revenue * 100, 1) : 0.0,
            ];
        }

        usort($rows, fn (array $a, array $b): int => $b['revenue'] <=> $a['revenue']);

        foreach ($rows as &$row) {
            $row['share'] = $totalRevenue > 0 ? round($row['revenue'] / $totalRevenue * 100, 1) : 0.0;
        }
        unset($row);

        return ['rows' => $rows, 'accounts_count' => count($rows)];
    }

    /**
     * @return array<string, mixed>
     */
    public function abcAnalysis(Seller $seller, CarbonInterface $start, CarbonInterface $end, ?string $marketplace = null): array
    {
        $sales = $this->listingSales($seller, $start, $end, $marketplace);
        $catalog = $this->data->catalog($seller);
        $rows = [];

        foreach ($sales as $listingId => $row) {
            if (! isset($catalog[$listingId]) || $row['revenue'] <= 0) {
                continue;
            }

            $rows[] = [
                'id' => $listingId,
                'name' => $catalog[$listingId]['name'],
                'short_label' => $catalog[$listingId]['short_label'],
                'revenue' => $row['revenue'],
            ];
        }

        usort($rows, fn (array $a, array $b): int => $b['revenue'] <=> $a['revenue']);

        $total = array_sum(array_column($rows, 'revenue'));
        $groups = [
            'a' => ['count' => 0, 'revenue' => 0.0],
            'b' => ['count' => 0, 'revenue' => 0.0],
            'c' => ['count' => 0, 'revenue' => 0.0],
        ];
        $cumulative = 0.0;
        $top = [];

        foreach ($rows as $row) {
            $cumulative += $total > 0 ? $row['revenue'] / $total * 100 : 0;
            $group = $cumulative <= 80 ? 'a' : ($cumulative <= 95 ? 'b' : 'c');
            $groups[$group]['count']++;
            $groups[$group]['revenue'] += $row['revenue'];

            if ($group === 'a' && count($top) < 3) {
                $top[] = [
                    'name' => $row['name'],
                    'short_label' => $row['short_label'],
                    'share' => $total > 0 ? round($row['revenue'] / $total * 100, 1) : 0.0,
                ];
            }
        }

        foreach ($groups as $key => $group) {
            $groups[$key]['share'] = $total > 0 ? round($group['revenue'] / $total * 100, 1) : 0.0;
            $groups[$key]['revenue'] = round($group['revenue'], 2);
        }

        return [
            'a' => $groups['a'],
            'b' => $groups['b'],
            'c' => $groups['c'],
            'total' => round($total, 2),
            'top' => $top,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function topProducts(Seller $seller, CarbonInterface $start, CarbonInterface $end, ?string $marketplace = null, int $limit = 6): array
    {
        $sales = $this->listingSales($seller, $start, $end, $marketplace);
        $catalog = $this->data->catalog($seller);
        $daysInPeriod = max(1, (int) $start->diffInDays($end->startOfDay()) + 1);
        $rows = [];

        foreach ($sales as $listingId => $sale) {
            if (! isset($catalog[$listingId]) || $sale['revenue'] <= 0) {
                continue;
            }

            $listing = $catalog[$listingId];
            $days = $this->daysOfStock($listing, $sale['units'], $daysInPeriod);
            $stockTone = $this->daysTone($days);

            $rows[] = [
                'id' => $listingId,
                'name' => $listing['name'],
                'sku' => $listing['sku'],
                'initials' => $listing['initials'],
                'has_photo' => $listing['has_photo'],
                'marketplace' => [
                    'key' => $listing['marketplace'],
                    'label' => $listing['marketplace_label'],
                    'short_label' => $listing['short_label'],
                    'dot_class' => $listing['dot_class'],
                ],
                'revenue' => $sale['revenue'],
                'units' => $sale['units'],
                'margin' => $listing['margin'],
                'drr' => round($this->adsRate() * 100, 1),
                'stock_days' => $days,
                'stock_tone' => $stockTone,
                'stock_width' => $days !== null ? (int) min(100, max(8, round($days / 60 * 100))) : 0,
            ];
        }

        usort($rows, fn (array $a, array $b): int => $b['revenue'] <=> $a['revenue']);

        return array_slice($rows, 0, $limit);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function revenueStructure(Seller $seller, CarbonInterface $start, CarbonInterface $end, ?string $marketplace = null): array
    {
        $sales = $this->listingSales($seller, $start, $end, $marketplace);
        $catalog = $this->data->catalog($seller);
        $buckets = [];

        foreach ($sales as $listingId => $sale) {
            $listing = $catalog[$listingId] ?? null;

            if (! $listing || $sale['revenue'] <= 0) {
                continue;
            }

            $key = $listing['category_key'];
            $buckets[$key] ??= ['label' => $listing['category'], 'revenue' => 0.0];
            $buckets[$key]['revenue'] += $sale['revenue'];
        }

        uasort($buckets, fn (array $a, array $b): int => $b['revenue'] <=> $a['revenue']);

        $total = array_sum(array_column($buckets, 'revenue'));
        $rows = [];

        foreach (array_slice($buckets, 0, 6, true) as $index => $bucket) {
            $rows[] = [
                'key' => $index,
                'label' => $bucket['label'],
                'revenue' => round($bucket['revenue'], 2),
                'percent' => $total > 0 ? round($bucket['revenue'] / $total * 100, 1) : 0.0,
                'color' => self::CATEGORY_COLORS[count($rows) % count(self::CATEGORY_COLORS)],
            ];
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function productRows(Seller $seller, CabinetPeriod $period, ?string $marketplace = null): array
    {
        return $this->readCache->rememberPeriodRows(
            'product_rows',
            $seller,
            $period,
            $marketplace,
            function () use ($seller, $period, $marketplace): array {
                [$from, $to] = $period->range();
                $sales = $this->listingSales($seller, $from, $to, $marketplace);
                $rows = [];

                foreach ($this->data->catalog($seller) as $listingId => $listing) {
                    if ($marketplace !== null && $listing['marketplace'] !== $marketplace) {
                        continue;
                    }

                    $sale = $sales[$listingId] ?? ['units' => 0, 'revenue' => 0.0];
                    $status = ProductStatus::from($listing['status']);

                    $rows[] = [
                        'id' => $listingId,
                        'name' => $listing['name'],
                        'sku' => $listing['sku'],
                        'initials' => $listing['initials'],
                        'has_photo' => $listing['has_photo'],
                        'category' => $listing['category'],
                        'marketplace' => [
                            'key' => $listing['marketplace'],
                            'label' => $listing['marketplace_label'],
                            'short_label' => $listing['short_label'],
                            'dot_class' => $listing['dot_class'],
                        ],
                        'store' => $listing['account_name'],
                        'store_id' => $listing['account_id'],
                        'price' => Format::currency($listing['price']),
                        'price_raw' => $listing['price'],
                        'cost' => Format::currency($listing['cost'], 2),
                        'cost_raw' => $listing['cost'],
                        'cost_input' => $listing['cost'] !== null
                            ? (string) round((float) $listing['cost'], 2)
                            : '',
                        'margin' => Format::percent($listing['margin'], 1),
                        'margin_raw' => $listing['margin'],
                        'margin_low' => $listing['margin'] !== null
                            && $listing['margin'] < (float) config('cabinet.analytics.low_margin_percent', 15.0),
                        'stock' => Format::number($listing['available']).' '.__('mypolka.cabinet.units.pcs'),
                        'stock_raw' => $listing['available'],
                        'status' => [
                            'key' => $status->value,
                            'label' => $status->label(),
                            'badge_class' => BadgeVariants::classes('light', $status->badgeColor(), 'sm'),
                        ],
                        'sales' => [
                            'units' => Format::number($sale['units']),
                            'units_raw' => $sale['units'],
                            'revenue' => Format::currency($sale['revenue']),
                            'revenue_raw' => $sale['revenue'],
                        ],
                    ];
                }

                return $rows;
            },
        );
    }

    /**
     * @return array{cards: list<array<string, mixed>>, donut: array<string, mixed>}
     */
    public function productInsights(Seller $seller, CabinetPeriod $period, ?string $marketplace = null): array
    {
        [$from, $to] = $period->range();
        $sales = $this->listingSales($seller, $from, $to, $marketplace);
        $listings = array_filter(
            $this->data->catalog($seller),
            fn (array $listing): bool => $marketplace === null || $listing['marketplace'] === $marketplace,
        );

        $channels = [];
        $withSales = 0;
        $withoutPhoto = 0;

        foreach ($listings as $listingId => $listing) {
            $channels[$listing['marketplace']] = ($channels[$listing['marketplace']] ?? 0) + 1;
            $withoutPhoto += $listing['has_photo'] ? 0 : 1;
            $withSales += ($sales[$listingId]['units'] ?? 0) > 0 ? 1 : 0;
        }

        $cards = [
            [
                'key' => 'sku',
                'icon' => 'box',
                'label' => __('mypolka.cabinet.products.cards.sku'),
                'value' => Format::number(count($listings)),
                'hint' => __('mypolka.cabinet.products.cards.sku_hint'),
                'tone' => null,
            ],
            [
                'key' => 'no_photo',
                'icon' => 'camera',
                'label' => __('mypolka.cabinet.products.cards.no_photo'),
                'value' => Format::number($withoutPhoto),
                'hint' => __('mypolka.cabinet.products.cards.no_photo_hint'),
                'tone' => $withoutPhoto > 0 ? 'amber' : 'green',
            ],
        ];

        foreach ($this->data->marketplaceKeys($seller) as $key) {
            if ($marketplace !== null && $key !== $marketplace) {
                continue;
            }

            $config = config('marketplaces.'.$key);
            $cards[] = [
                'key' => 'channel_'.$key,
                'icon' => 'users',
                'label' => __($config['short_label'] ?? $config['label']),
                'value' => Format::number($channels[$key] ?? 0),
                'hint' => __('mypolka.cabinet.products.cards.channel_hint'),
                'tone' => null,
            ];
        }

        $cards[] = [
            'key' => 'with_sales',
            'icon' => 'trending-up',
            'label' => __('mypolka.cabinet.products.cards.with_sales'),
            'value' => Format::number($withSales),
            'hint' => __('mypolka.cabinet.products.cards.with_sales_hint'),
            'tone' => null,
        ];

        $segments = [];
        $labels = [];
        $series = [];
        $colors = [];

        foreach ($this->data->marketplaceKeys($seller) as $key) {
            $count = $channels[$key] ?? 0;

            if ($count <= 0) {
                continue;
            }

            $config = config('marketplaces.'.$key);
            $labels[] = __($config['label']);
            $series[] = $count;
            $colors[] = $config['color'];
            $segments[] = [
                'key' => $key,
                'label' => __($config['short_label'] ?? $config['label']),
                'value' => Format::number($count),
                'raw' => $count,
                'percent' => count($listings) > 0 ? round($count / count($listings) * 100, 1) : 0.0,
                'percent_formatted' => Format::percent(count($listings) > 0 ? round($count / count($listings) * 100, 1) : 0.0),
                'color' => $config['color'],
            ];
        }

        $totalRevenue = 0.0;
        $topProducts = [];

        foreach ($listings as $listingId => $listing) {
            $revenue = (float) ($sales[$listingId]['revenue'] ?? 0.0);

            if ($revenue <= 0) {
                continue;
            }

            $totalRevenue += $revenue;
            $channel = config('marketplaces.'.$listing['marketplace']);
            $topProducts[] = [
                'key' => $listingId,
                'label' => $listing['name'],
                'value' => Format::currency($revenue),
                'raw' => $revenue,
                'percent' => 0.0,
                'percent_formatted' => Format::percent(0.0),
                'color' => $channel['color'] ?? '#465FFF',
            ];
        }

        usort($topProducts, fn (array $a, array $b): int => $b['raw'] <=> $a['raw']);
        $topProducts = array_slice($topProducts, 0, 5);

        foreach ($topProducts as &$product) {
            $product['percent'] = $totalRevenue > 0
                ? round($product['raw'] / $totalRevenue * 100, 1)
                : 0.0;
            $product['percent_formatted'] = Format::percent($product['percent']);
        }
        unset($product);

        return [
            'cards' => $cards,
            'donut' => [
                'title' => __('mypolka.cabinet.products.donut_title'),
                'total' => Format::number(count($listings)).' '.__('mypolka.cabinet.units.sku'),
                'labels' => $labels,
                'series' => $series,
                'colors' => $colors,
                'segments' => $segments,
            ],
            'details' => [
                'title' => __('mypolka.cabinet.products.details.title'),
                'subtitle' => __('mypolka.cabinet.products.details.subtitle'),
                'total' => Format::currency($totalRevenue),
                'items' => $topProducts,
                'empty' => __('mypolka.cabinet.products.details.empty'),
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function stockRows(Seller $seller, CabinetPeriod $period, ?string $marketplace = null): array
    {
        return $this->readCache->rememberStockRows(
            $seller,
            $period,
            $marketplace,
            function () use ($seller, $period, $marketplace): array {
                [$from, $to] = $period->range();
                $sales = $this->listingSales($seller, $from, $to, $marketplace);
                $daysInPeriod = max(1, (int) $from->diffInDays($to->startOfDay()) + 1);

                if ($this->data->realMarketplaces($seller) !== []) {
                    $realRows = $this->snapshotStockRows($seller, $marketplace, $sales, $daysInPeriod);

                    if ($realRows !== []) {
                        return $realRows;
                    }
                }

                $rows = [];

                foreach ($this->data->catalog($seller) as $listingId => $listing) {
                    if ($marketplace !== null && $listing['marketplace'] !== $marketplace) {
                        continue;
                    }

                    $units = $sales[$listingId]['units'] ?? 0;
                    $days = $this->daysOfStock($listing, $units, $daysInPeriod);
                    $tone = $this->daysTone($days);

                    $rows[] = [
                        'id' => $listingId,
                        'name' => $listing['name'],
                        'sku' => $listing['sku'],
                        'initials' => $listing['initials'],
                        'marketplace' => [
                            'key' => $listing['marketplace'],
                            'label' => $listing['marketplace_label'],
                            'short_label' => $listing['short_label'],
                            'dot_class' => $listing['dot_class'],
                        ],
                        'store' => $listing['account_name'],
                        'store_id' => $listing['account_id'],
                        'listing_id' => $listingId,
                        'warehouse_id' => (string) ($listing['warehouse_id'] ?? ''),
                        'scheme' => 'fbs',
                        'warehouse' => [
                            'id' => $listing['warehouse_id'],
                            'name' => $listing['warehouse_name'],
                        ],
                        'available' => Format::number($listing['available']).' '.__('mypolka.cabinet.units.pcs'),
                        'available_raw' => $listing['available'],
                        'avg_daily_sales' => Format::number($units / $daysInPeriod, 1),
                        'avg_daily_sales_raw' => $units / $daysInPeriod,
                        'days_of_stock' => $days !== null ? Format::number($days, 1) : null,
                        'days_of_stock_raw' => $days,
                        'days_badge_class' => $tone === 'gray'
                            ? BadgeVariants::classes('light', 'gray', 'sm')
                            : BadgeVariants::classes('light', $tone, 'sm'),
                        'in_transit' => Format::number($listing['in_transit']).' '.__('mypolka.cabinet.units.pcs'),
                        'in_transit_raw' => $listing['in_transit'],
                    ];
                }

                return $rows;
            },
        );
    }

    /**
     * @param  array<string, array{units: int, revenue: float}>  $sales
     * @return list<array<string, mixed>>
     */
    private function snapshotStockRows(Seller $seller, ?string $marketplace, array $sales, int $daysInPeriod): array
    {
        $marketplaces = $this->data->realMarketplaces($seller);

        if ($marketplace !== null) {
            if (! in_array($marketplace, $marketplaces, true)) {
                return [];
            }

            $marketplaces = [$marketplace];
        }

        $snapshots = ProductStockSnapshot::query()
            ->whereIn('seller_id', $this->data->realStoreIds($seller))
            ->whereIn('marketplace', $marketplaces)
            ->current()
            ->orderBy('warehouse_name')
            ->orderBy('sku')
            ->get();

        if ($snapshots->isEmpty()) {
            return [];
        }

        $catalog = $this->data->catalog($seller);
        $rows = [];

        foreach ($snapshots as $snapshot) {
            $marketplaceKey = (string) $snapshot->marketplace;
            $sku = (string) ($snapshot->sku ?: ($snapshot->offer_id ?: $snapshot->external_product_id));
            $listingId = $marketplaceKey.':'.$sku;
            $listing = $catalog[$listingId] ?? null;

            if ($listing === null) {
                continue;
            }

            $marketplaceData = $this->data->marketplace($marketplaceKey);
            $units = (int) ($sales[$listingId]['units'] ?? 0);
            $days = $this->daysOfStock(['available' => (int) $snapshot->available], $units, $daysInPeriod);
            $tone = $this->daysTone($days);

            $rows[] = [
                'id' => $listingId.':'.$snapshot->warehouse_id.':'.$snapshot->scheme,
                'name' => $listing['name'],
                'sku' => $sku,
                'initials' => $listing['initials'],
                'marketplace' => [
                    'key' => $marketplaceKey,
                    'label' => $marketplaceData['label'],
                    'short_label' => $marketplaceData['short_label'],
                    'dot_class' => $marketplaceData['dot_class'],
                ],
                'store' => $listing['account_name'],
                'store_id' => $listing['account_id'],
                'listing_id' => $listingId,
                'warehouse_id' => (string) $snapshot->warehouse_id,
                'scheme' => (string) $snapshot->scheme,
                'warehouse' => [
                    'id' => (string) $snapshot->warehouse_id,
                    'name' => $snapshot->warehouse_name ?: __('mypolka.cabinet.warehouses.'.$marketplaceKey),
                ],
                'available' => Format::number((int) $snapshot->available).' '.__('mypolka.cabinet.units.pcs'),
                'available_raw' => (int) $snapshot->available,
                'avg_daily_sales' => Format::number($units / $daysInPeriod, 1),
                'avg_daily_sales_raw' => $units / $daysInPeriod,
                'days_of_stock' => $days !== null ? Format::number($days, 1) : null,
                'days_of_stock_raw' => $days,
                'days_badge_class' => $tone === 'gray'
                    ? BadgeVariants::classes('light', 'gray', 'sm')
                    : BadgeVariants::classes('light', $tone, 'sm'),
                'in_transit' => Format::number((int) $snapshot->in_transit).' '.__('mypolka.cabinet.units.pcs'),
                'in_transit_raw' => (int) $snapshot->in_transit,
            ];
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function stockHistory(
        Seller $seller,
        string $listingId,
        string $warehouseId,
        string $scheme,
        CabinetPeriod $period,
    ): ?array {
        $listing = $this->data->catalog($seller)[$listingId] ?? null;

        if ($listing === null) {
            return null;
        }

        [$from, $to] = $period->range();
        $points = [];
        $marketplace = (string) $listing['marketplace'];
        $currentAvailable = (int) $listing['available'];
        $currentInTransit = (int) $listing['in_transit'];
        $currentSnapshot = null;
        $warehouseName = $listing['warehouse_name'] ?: __('mypolka.cabinet.warehouses.'.$marketplace);

        if ($seller->usesDemoData()) {
            $points = $this->demoStockPoints($seller, $listingId, $warehouseId, $scheme, $from, $to, $currentAvailable, $currentInTransit);
        } else {
            $listingSellerId = (int) ($listing['seller_id'] ?? $seller->id);
            $snapshots = ProductStockSnapshot::query()
                ->where('seller_id', $listingSellerId)
                ->where('marketplace', $marketplace)
                ->where('sku', (string) $listing['sku'])
                ->where('warehouse_id', $warehouseId)
                ->where('scheme', $scheme)
                ->whereBetween('snapshot_date', [
                    CarbonImmutable::parse($from)->startOfDay(),
                    CarbonImmutable::parse($to)->endOfDay(),
                ])
                ->orderBy('snapshot_date')
                ->get();
            $currentSnapshot = ProductStockSnapshot::query()
                ->where('seller_id', $listingSellerId)
                ->where('marketplace', $marketplace)
                ->where('sku', (string) $listing['sku'])
                ->where('warehouse_id', $warehouseId)
                ->where('scheme', $scheme)
                ->where('is_current', true)
                ->orderByDesc('snapshot_date')
                ->first();
            $currentAvailable = (int) ($currentSnapshot?->available ?? $currentAvailable);
            $currentInTransit = (int) ($currentSnapshot?->in_transit ?? $currentInTransit);
            $warehouseName = $currentSnapshot?->warehouse_name ?: $warehouseName;
            $points = $snapshots->map(fn (ProductStockSnapshot $snapshot): array => [
                'date' => CarbonImmutable::parse($snapshot->snapshot_date->toDateString()),
                'available' => (int) $snapshot->available,
                'in_transit' => (int) $snapshot->in_transit,
                'warehouse_name' => $snapshot->warehouse_name,
            ])->all();
        }

        $availableValues = array_column($points, 'available');
        $latest = $points !== [] ? $points[count($points) - 1] : null;
        $minimum = $points !== [] ? min($availableValues) : $currentAvailable;
        $maximum = $points !== [] ? max($availableValues) : $currentAvailable;
        $updated = $latest['date'] ?? $currentSnapshot?->snapshot_date;
        $history = array_map(
            fn (array $point): array => [
                'date' => Format::date($point['date']),
                'date_iso' => $point['date']->toDateString(),
                'available' => Format::number($point['available']).' '.__('mypolka.cabinet.units.pcs'),
                'available_raw' => $point['available'],
                'in_transit' => Format::number($point['in_transit']).' '.__('mypolka.cabinet.units.pcs'),
                'in_transit_raw' => $point['in_transit'],
            ],
            array_slice(array_reverse($points), 0, 30),
        );

        return [
            'id' => $listingId,
            'name' => $listing['name'],
            'sku' => $listing['sku'],
            'initials' => $listing['initials'],
            'store' => $listing['account_name'],
            'marketplace' => $this->data->marketplace($listing['marketplace']),
            'warehouse' => [
                'id' => $warehouseId,
                'name' => $warehouseName,
            ],
            'scheme' => strtoupper($scheme),
            'period_label' => $period->label(),
            'from' => CarbonImmutable::parse($from)->toDateString(),
            'to' => CarbonImmutable::parse($to)->toDateString(),
            'available' => Format::number($currentAvailable).' '.__('mypolka.cabinet.units.pcs'),
            'available_raw' => $currentAvailable,
            'in_transit' => Format::number($currentInTransit).' '.__('mypolka.cabinet.units.pcs'),
            'in_transit_raw' => $currentInTransit,
            'min_available' => Format::number($minimum),
            'min_available_raw' => $minimum,
            'max_available' => Format::number($maximum),
            'max_available_raw' => $maximum,
            'updated' => $updated !== null ? Format::date($updated) : null,
            'updated_raw' => $updated?->toDateString(),
            'chart' => Sparkline::paths($availableValues),
            'history' => $history,
        ];
    }

    /**
     * @return list<array{date: CarbonImmutable, available: int, in_transit: int}>
     */
    private function demoStockPoints(
        Seller $seller,
        string $listingId,
        string $warehouseId,
        string $scheme,
        CarbonInterface $from,
        CarbonInterface $to,
        int $available,
        int $inTransit,
    ): array {
        $start = CarbonImmutable::parse($from)->startOfDay();
        $end = CarbonImmutable::parse($to)->startOfDay();
        $days = max(1, (int) round(($end->getTimestamp() - $start->getTimestamp()) / 86400) + 1);
        $step = max(1, (int) ceil($days / 28));
        $seed = (int) crc32('stock-history|'.$seller->id.'|'.$listingId.'|'.$warehouseId.'|'.$scheme);
        $points = [];

        for ($offset = 0; $offset < $days; $offset += $step) {
            $date = $start->addDays($offset);
            $wave = sin(($offset + ($seed % 31)) / 4.3) * 0.22;
            $points[] = [
                'date' => $date,
                'available' => max(0, (int) round($available * (1 + $wave))),
                'in_transit' => max(0, (int) round($inTransit * (1 + ($wave / 2)))),
            ];
        }

        return $points;
    }

    /**
     * @return array{cards: list<array<string, mixed>>, donut: array<string, mixed>}
     */
    public function stockInsights(Seller $seller, CabinetPeriod $period, ?string $marketplace = null): array
    {
        $rows = $this->stockRows($seller, $period, $marketplace);
        $summary = $this->stockSummary($rows);
        $available = $summary['available'];
        $transit = $summary['in_transit'];
        $deficit = $summary['deficit'];
        $averageDays = $summary['average_days'];
        $byChannel = [];

        foreach ($rows as $row) {
            $key = $row['marketplace']['key'];
            $byChannel[$key] = ($byChannel[$key] ?? 0) + $row['available_raw'];
        }

        $cards = [
            [
                'key' => 'available',
                'icon' => 'layers',
                'label' => __('mypolka.cabinet.stocks.cards.available'),
                'value' => Format::number($available).' '.__('mypolka.cabinet.units.pcs'),
                'hint' => __('mypolka.cabinet.stocks.cards.available_hint'),
                'tone' => null,
            ],
            [
                'key' => 'in_transit',
                'icon' => 'truck',
                'label' => __('mypolka.cabinet.stocks.cards.in_transit'),
                'value' => Format::number($transit).' '.__('mypolka.cabinet.units.pcs'),
                'hint' => __('mypolka.cabinet.stocks.cards.in_transit_hint'),
                'tone' => null,
            ],
            [
                'key' => 'deficit',
                'icon' => 'alert-triangle',
                'label' => __('mypolka.cabinet.stocks.cards.deficit'),
                'value' => Format::number($deficit),
                'hint' => __('mypolka.cabinet.stocks.cards.deficit_hint'),
                'tone' => $deficit > 0 ? 'red' : 'green',
            ],
            [
                'key' => 'average_days',
                'icon' => 'time',
                'label' => __('mypolka.cabinet.stocks.cards.average_days'),
                'value' => Format::number($averageDays).' '.__('mypolka.cabinet.units.days'),
                'hint' => __('mypolka.cabinet.stocks.cards.average_days_hint'),
                'tone' => null,
            ],
        ];

        $labels = [];
        $series = [];
        $colors = [];
        $segments = [];
        $totalAvailable = array_sum($byChannel);

        foreach ($this->data->marketplaceKeys($seller) as $key) {
            $value = (float) ($byChannel[$key] ?? 0);

            if ($value <= 0) {
                continue;
            }

            $config = config('marketplaces.'.$key);
            $labels[] = __($config['label']);
            $series[] = $value;
            $colors[] = $config['color'];
            $segments[] = [
                'key' => $key,
                'label' => __($config['short_label'] ?? $config['label']),
                'value' => Format::number($value).' '.__('mypolka.cabinet.units.pcs'),
                'raw' => $value,
                'percent' => $totalAvailable > 0 ? round($value / $totalAvailable * 100, 1) : 0.0,
                'percent_formatted' => Format::percent($totalAvailable > 0 ? round($value / $totalAvailable * 100, 1) : 0.0),
                'color' => $config['color'],
            ];
        }

        $byWarehouse = [];

        foreach ($rows as $row) {
            $warehouseId = (string) ($row['warehouse']['id'] ?? '');
            $warehouseName = $row['warehouse']['name'] ?? null;
            $availableRaw = (int) $row['available_raw'];

            if ($warehouseId === '' || blank($warehouseName) || $availableRaw <= 0) {
                continue;
            }

            $byWarehouse[$warehouseId] ??= [
                'key' => $warehouseId,
                'label' => $warehouseName,
                'raw' => 0,
                'marketplace' => $row['marketplace']['key'],
            ];
            $byWarehouse[$warehouseId]['raw'] += $availableRaw;
        }

        $warehouseItems = [];

        foreach ($byWarehouse as $warehouse) {
            $config = config('marketplaces.'.$warehouse['marketplace']);
            $percent = $available > 0
                ? round($warehouse['raw'] / $available * 100, 1)
                : 0.0;
            $warehouseItems[] = [
                'key' => $warehouse['key'],
                'label' => $warehouse['label'],
                'value' => Format::number($warehouse['raw']).' '.__('mypolka.cabinet.units.pcs'),
                'raw' => $warehouse['raw'],
                'percent' => $percent,
                'percent_formatted' => Format::percent($percent),
                'color' => $config['color'] ?? '#465FFF',
            ];
        }

        usort($warehouseItems, fn (array $a, array $b): int => $b['raw'] <=> $a['raw']);
        $warehouseItems = array_slice($warehouseItems, 0, 5);

        return [
            'cards' => $cards,
            'donut' => [
                'title' => __('mypolka.cabinet.stocks.donut_title'),
                'total' => Format::number($available).' '.__('mypolka.cabinet.units.pcs'),
                'labels' => $labels,
                'series' => $series,
                'colors' => $colors,
                'segments' => $segments,
            ],
            'details' => [
                'title' => __('mypolka.cabinet.stocks.details.title'),
                'subtitle' => __('mypolka.cabinet.stocks.details.subtitle'),
                'total' => Format::number($available).' '.__('mypolka.cabinet.units.pcs'),
                'items' => $warehouseItems,
                'empty' => __('mypolka.cabinet.stocks.details.empty'),
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{available: int, in_transit: int, deficit: int, average_days: float}
     */
    public function stockSummary(array $rows): array
    {
        $deficit = 0;
        $days = array_values(array_filter(
            array_column($rows, 'days_of_stock_raw'),
            fn ($value): bool => $value !== null,
        ));

        foreach ($rows as $row) {
            if ($row['days_of_stock_raw'] !== null
                && $row['days_of_stock_raw'] < (int) config('cabinet.stock.low_days', 7)) {
                $deficit++;
            }
        }

        return [
            'available' => (int) array_sum(array_column($rows, 'available_raw')),
            'in_transit' => (int) array_sum(array_column($rows, 'in_transit_raw')),
            'deficit' => $deficit,
            'average_days' => count($days) > 0 ? array_sum($days) / count($days) : 0.0,
        ];
    }

    private function daysOfStock(array $listing, int $units, int $daysInPeriod): ?float
    {
        if ($listing['available'] <= 0) {
            return 0.0;
        }

        $avgDaily = $units / max(1, $daysInPeriod);

        if ($avgDaily <= 0) {
            return null;
        }

        return round($listing['available'] / $avgDaily, 1);
    }

    private function daysTone(?float $days): string
    {
        if ($days === null) {
            return 'gray';
        }

        return match (true) {
            $days < (int) config('cabinet.stock.low_days', 7) => 'error',
            $days < (int) config('cabinet.stock.warning_days', 14) => 'warning',
            default => 'success',
        };
    }

    /**
     * Real stores have a single marketplace each. Using that key internally
     * lets the overview, breakdowns and alerts share one aggregate pass
     * instead of computing the same figures once for "all" and again for it.
     */
    private function normalizedMarketplace(Seller $seller, ?string $marketplace): ?string
    {
        if ($marketplace !== null) {
            return $marketplace;
        }

        $keys = $this->data->realMarketplaces($seller);

        return count($keys) === 1 ? $keys[0] : null;
    }

    /**
     * @return array<string, float|int>
     */
    private function emptyBucket(): array
    {
        return [
            'revenue' => 0.0,
            'orders' => 0,
            'units' => 0,
            'cogs' => 0.0,
            'commission' => 0.0,
            'logistics' => 0.0,
            'storage' => 0.0,
            'ads' => 0.0,
            'tax' => 0.0,
            'net_profit' => 0.0,
        ];
    }

    /**
     * @param  array<string, float|int>  $bucket
     * @return array<string, float|int>
     */
    private function finalizeBucket(array $bucket, ?float $ads = null): array
    {
        $bucket['storage'] = round($bucket['revenue'] * $this->storageRate(), 2);
        $bucket['ads'] = $ads !== null
            ? round($ads, 2)
            : round($bucket['revenue'] * $this->adsRate(), 2);
        $bucket['tax'] = round($bucket['revenue'] * $this->taxRate(), 2);
        $bucket['net_profit'] = round(
            $bucket['revenue'] - $bucket['cogs'] - $bucket['commission'] - $bucket['logistics'] - $bucket['storage'] - $bucket['ads'] - $bucket['tax'],
            2,
        );

        return $bucket;
    }
}
