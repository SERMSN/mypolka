<?php

namespace App\Services\Cabinet;

use App\Models\Order;
use App\Models\Seller;
use App\Support\Cabinet\CabinetPeriod;
use App\Support\Format;

/**
 * Per-product and store-level unit economics built on the demo order fixture.
 */
class CabinetUnitEconomicsService
{
    private const COLORS = [
        'cost' => '#F0A028',
        'commission' => '#465FFF',
        'logistics' => '#2FA8D8',
        'storage' => '#A8ADB5',
        'ads' => '#CB11AB',
        'tax' => '#E0665F',
        'profit' => '#12B76A',
        'loss' => '#F04438',
        'revenue' => '#465FFF',
    ];

    public function __construct(
        private readonly CabinetDataService $data,
        private readonly CabinetAnalyticsService $analytics,
        private readonly CabinetReadCache $cache,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(Seller $seller, CabinetPeriod $period, ?string $marketplace = null): array
    {
        return $this->cache->rememberPeriodRows(
            'unit_economics_summary',
            $seller,
            $period,
            $marketplace,
            function () use ($seller, $period, $marketplace): array {
                [$from, $to] = $period->range();
                $totals = $this->analytics->aggregate($seller, $from, $to, $marketplace)['totals'];
                $revenue = (float) $totals['revenue'];
                $profit = (float) $totals['net_profit'];
                $expenses = round($revenue - $profit, 2);
                $units = (int) $totals['units'];
                $margin = (float) $totals['margin'];
                $drr = (float) $totals['drr'];
                $rows = $this->rows($seller, $period, $marketplace);

                $parts = [
                    ['key' => 'cost', 'amount' => (float) $totals['cogs']],
                    ['key' => 'commission', 'amount' => (float) $totals['commission']],
                    ['key' => 'logistics', 'amount' => (float) $totals['logistics']],
                    ['key' => 'storage', 'amount' => (float) $totals['storage']],
                    ['key' => 'ads', 'amount' => (float) $totals['ads']],
                    ['key' => 'tax', 'amount' => (float) $totals['tax']],
                    ['key' => 'profit', 'amount' => $profit],
                ];

                $cards = [
                    [
                        'key' => 'revenue',
                        'icon' => 'bar-chart',
                        'label' => __('mypolka.cabinet.unit_economics.cards.revenue'),
                        'value' => Format::currency($revenue),
                        'hint' => __('mypolka.cabinet.unit_economics.cards.revenue_hint'),
                        'tone' => null,
                    ],
                    [
                        'key' => 'expenses',
                        'icon' => 'receipt',
                        'label' => __('mypolka.cabinet.unit_economics.cards.expenses'),
                        'value' => Format::currency($expenses),
                        'hint' => __('mypolka.cabinet.unit_economics.cards.expenses_hint'),
                        'tone' => null,
                    ],
                    [
                        'key' => 'profit',
                        'icon' => 'trending-up',
                        'label' => __('mypolka.cabinet.unit_economics.cards.profit'),
                        'value' => Format::currency($profit),
                        'hint' => __('mypolka.cabinet.unit_economics.cards.profit_hint'),
                        'tone' => $profit >= 0 ? 'green' : 'red',
                    ],
                    [
                        'key' => 'margin',
                        'icon' => 'percent',
                        'label' => __('mypolka.cabinet.unit_economics.cards.margin'),
                        'value' => Format::percent($margin, 1),
                        'hint' => __('mypolka.cabinet.unit_economics.cards.margin_hint'),
                        'tone' => $margin >= 0 ? 'green' : 'red',
                    ],
                    [
                        'key' => 'drr',
                        'icon' => 'percent',
                        'label' => __('mypolka.cabinet.unit_economics.cards.drr'),
                        'value' => Format::percent($drr, 1),
                        'hint' => __('mypolka.cabinet.unit_economics.cards.drr_hint'),
                        'tone' => $drr > (float) config('cabinet.unit_economics.drr_threshold', 25.0)
                            ? 'red'
                            : ($drr > (float) config('cabinet.unit_economics.drr_warning_threshold', 10.0)
                                ? 'amber'
                                : 'green'),
                    ],
                ];

                return [
                    'cards' => $cards,
                    'structure' => $this->structure($revenue, $parts),
                    'potential' => $this->potential($totals, $revenue),
                    'products' => count($rows),
                    'units' => $units,
                    'composition_subtitle' => __('mypolka.cabinet.unit_economics.composition.subtitle', [
                        'products' => Format::number(count($rows)),
                        'units' => Format::number($units),
                    ]),
                    'revenue_formatted' => Format::currency($revenue),
                    'profit_formatted' => Format::currency($profit),
                    'profit_tone' => $profit >= 0 ? 'green' : 'red',
                    'period_label' => $period->label(),
                    'marketplace_label' => $marketplace
                        ? __(config('marketplaces.'.$marketplace.'.label'))
                        : __('mypolka.cabinet.filter.all'),
                ];
            },
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function rows(Seller $seller, CabinetPeriod $period, ?string $marketplace = null): array
    {
        return $this->cache->rememberPeriodRows(
            'unit_economics_rows',
            $seller,
            $period,
            $marketplace,
            function () use ($seller, $period, $marketplace): array {
                [$from, $to] = $period->range();
                $metrics = $this->metrics($seller, $period, $marketplace);
                $catalog = $this->data->catalog($seller);
                $rows = [];

                foreach ($metrics as $listingId => $metric) {
                    $listing = $catalog[$listingId] ?? null;

                    if ($listing === null || ($marketplace !== null && $listing['marketplace'] !== $marketplace)) {
                        continue;
                    }

                    if ($metric['units'] <= 0) {
                        continue;
                    }

                    $profit = $this->profit($metric);
                    $revenue = (float) $metric['revenue'];
                    $expenses = round($revenue - $profit, 2);
                    $margin = $revenue > 0 ? round($profit / $revenue * 100, 1) : 0.0;
                    $drr = $revenue > 0 ? round($metric['ads'] / $revenue * 100, 1) : 0.0;
                    $profitPerUnit = $metric['units'] > 0 ? round($profit / $metric['units'], 2) : 0.0;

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
                        'units' => Format::number($metric['units']),
                        'units_raw' => $metric['units'],
                        'revenue' => Format::currency($revenue),
                        'revenue_raw' => round($revenue, 2),
                        'expenses' => Format::currency($expenses),
                        'expenses_raw' => round($expenses, 2),
                        'profit' => Format::currency($profit),
                        'profit_raw' => round($profit, 2),
                        'profit_tone' => $profit >= 0 ? 'green' : 'red',
                        'margin' => Format::percent($margin, 1),
                        'margin_raw' => $margin,
                        'margin_tone' => $margin < 0
                            ? 'red'
                            : ($margin < (float) config('cabinet.analytics.low_margin_percent', 15.0) ? 'amber' : 'green'),
                        'drr' => Format::percent($drr, 1),
                        'drr_raw' => $drr,
                        'drr_tone' => $drr > (float) config('cabinet.unit_economics.drr_threshold', 25.0)
                            ? 'red'
                            : ($drr > (float) config('cabinet.unit_economics.drr_warning_threshold', 10.0)
                                ? 'amber'
                                : 'green'),
                        'profit_per_unit' => Format::currency($profitPerUnit),
                        'profit_per_unit_raw' => $profitPerUnit,
                    ];
                }

                return $rows;
            },
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function detail(Seller $seller, string $listingId, CabinetPeriod $period, ?string $marketplace = null): ?array
    {
        $catalog = $this->data->catalog($seller);
        $listing = $catalog[$listingId] ?? null;

        if ($listing === null || ($marketplace !== null && $listing['marketplace'] !== $marketplace)) {
            return null;
        }

        [$from, $to] = $period->range();
        $metric = $this->metrics($seller, $period, $marketplace)[$listingId] ?? $this->emptyMetric();
        $profit = $this->profit($metric);
        $revenue = (float) $metric['revenue'];
        $units = (int) $metric['units'];
        $expenses = round($revenue - $profit, 2);
        $margin = $revenue > 0 ? round($profit / $revenue * 100, 1) : 0.0;
        $drr = $revenue > 0 ? round($metric['ads'] / $revenue * 100, 1) : 0.0;
        $profitPerUnit = $units > 0 ? round($profit / $units, 2) : 0.0;
        $parts = [
            ['key' => 'cost', 'amount' => (float) $metric['cogs']],
            ['key' => 'commission', 'amount' => (float) $metric['commission']],
            ['key' => 'logistics', 'amount' => (float) $metric['logistics']],
            ['key' => 'storage', 'amount' => (float) $metric['storage']],
            ['key' => 'ads', 'amount' => (float) $metric['ads']],
            ['key' => 'tax', 'amount' => (float) $metric['tax']],
            ['key' => 'profit', 'amount' => $profit],
        ];
        $contributionPerUnit = $units > 0
            ? ($revenue - $metric['cogs'] - $metric['commission'] - $metric['logistics'] - $metric['storage'] - $metric['tax']) / $units
            : 0.0;
        $breakEvenUnits = $contributionPerUnit > 0 ? (int) ceil($metric['ads'] / $contributionPerUnit) : 0;
        $breakEvenReserve = max(0, $units - $breakEvenUnits);
        $averagePrice = $units > 0 ? $revenue / $units : (float) $listing['price'];

        return [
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
            'average_price' => Format::currency($averagePrice),
            'units' => Format::number($units),
            'units_raw' => $units,
            'revenue' => Format::currency($revenue),
            'revenue_raw' => round($revenue, 2),
            'expenses' => Format::currency($expenses),
            'expenses_raw' => round($expenses, 2),
            'profit' => Format::currency($profit),
            'profit_raw' => round($profit, 2),
            'profit_tone' => $profit >= 0 ? 'green' : 'red',
            'margin' => Format::percent($margin, 1),
            'margin_raw' => $margin,
            'drr' => Format::percent($drr, 1),
            'drr_raw' => $drr,
            'profit_per_unit' => Format::currency($profitPerUnit),
            'profit_per_unit_raw' => $profitPerUnit,
            'break_even_units' => Format::number($breakEvenUnits),
            'break_even_reserve' => Format::number($breakEvenReserve),
            'structure' => $this->structure($revenue, $parts, $units),
            'waterfall_period' => $this->waterfall($metric, $profit, false),
            'waterfall_unit' => $this->waterfall($metric, $profit, true),
            'scenarios' => $this->scenarios($listing, $metric, $profit, $averagePrice, $units),
            'period_label' => $period->label(),
        ];
    }

    /**
     * @return array<string, array{units: int, revenue: float, cogs: float, commission: float, logistics: float, storage: float, ads: float, tax: float}>
     */
    private function metrics(Seller $seller, CabinetPeriod $period, ?string $marketplace): array
    {
        return $this->cache->rememberPeriodRows(
            'unit_economics_metrics',
            $seller,
            $period,
            $marketplace,
            function () use ($seller, $period, $marketplace): array {
                [$from, $to] = $period->range();
                $catalog = $this->data->catalog($seller);
                $metrics = [];
                $actualAds = $this->analytics->usesActualAdvertising($seller, $marketplace)
                    ? $this->analytics->adSpend($seller, $from, $to, $marketplace)
                    : null;

                foreach ($this->data->ordersBetween($seller, $from, $to) as $order) {
                    if ($order->ordered_at->lt($from) || $order->ordered_at->gt($to)) {
                        continue;
                    }

                    if ($marketplace !== null && $order->marketplace !== $marketplace) {
                        continue;
                    }

                    if (! in_array($order->status, Order::BILLABLE_STATUSES, true)) {
                        continue;
                    }

                    $items = $order->items->filter(
                        fn ($item): bool => $item->sku && isset($catalog[$order->marketplace.':'.$item->sku]),
                    );

                    if ($items->isEmpty()) {
                        continue;
                    }

                    $orderRevenue = $items->sum(fn ($item): float => (float) $item->price * (int) $item->quantity);
                    $logisticsCost = $this->data->logisticsCost($order->marketplace);
                    $commissionRate = $this->data->commissionRate($order->marketplace);

                    foreach ($items as $item) {
                        $listingId = $order->marketplace.':'.$item->sku;
                        $lineRevenue = (float) $item->price * (int) $item->quantity;
                        $share = $orderRevenue > 0 ? $lineRevenue / $orderRevenue : 1 / $items->count();
                        $metric = $metrics[$listingId] ?? $this->emptyMetric();

                        $metric['units'] += (int) $item->quantity;
                        $metric['revenue'] += $lineRevenue;
                        $fallback = $catalog[$listingId]['cost'] ?? null;
                        $cost = $this->data->costAt($seller, (string) $item->sku, $order->ordered_at, $fallback);
                        $metric['cogs'] += (float) ($cost ?? 0) * (int) $item->quantity;
                        $metric['commission'] += $lineRevenue * $commissionRate;
                        $metric['logistics'] += $logisticsCost * $share;
                        $metric['storage'] += $lineRevenue * $this->analytics->storageRate();
                        if ($actualAds === null) {
                            $metric['ads'] += $lineRevenue * $this->analytics->adsRate();
                        }
                        $metric['tax'] += $lineRevenue * $this->analytics->taxRate();
                        $metrics[$listingId] = $metric;
                    }
                }

                if ($actualAds !== null) {
                    $totalRevenue = array_sum(array_map(
                        static fn (array $metric): float => (float) $metric['revenue'],
                        $metrics,
                    ));

                    if ($totalRevenue > 0) {
                        foreach ($metrics as &$metric) {
                            $metric['ads'] = $actualAds * $metric['revenue'] / $totalRevenue;
                        }
                        unset($metric);
                    }
                }

                foreach ($metrics as &$metric) {
                    $metric['revenue'] = round($metric['revenue'], 2);
                    $metric['cogs'] = round($metric['cogs'], 2);
                    $metric['commission'] = round($metric['commission'], 2);
                    $metric['logistics'] = round($metric['logistics'], 2);
                    $metric['storage'] = round($metric['storage'], 2);
                    $metric['ads'] = round($metric['ads'], 2);
                    $metric['tax'] = round($metric['tax'], 2);
                }
                unset($metric);

                return $metrics;
            },
        );
    }

    /**
     * @param  array<string, int|float>  $metric
     */
    private function profit(array $metric): float
    {
        return round(
            $metric['revenue']
                - $metric['cogs']
                - $metric['commission']
                - $metric['logistics']
                - $metric['storage']
                - $metric['ads']
                - $metric['tax'],
            2,
        );
    }

    /**
     * @return array{units: int, revenue: float, cogs: float, commission: float, logistics: float, storage: float, ads: float, tax: float}
     */
    private function emptyMetric(): array
    {
        return [
            'units' => 0,
            'revenue' => 0.0,
            'cogs' => 0.0,
            'commission' => 0.0,
            'logistics' => 0.0,
            'storage' => 0.0,
            'ads' => 0.0,
            'tax' => 0.0,
        ];
    }

    /**
     * @param  list<array{key: string, amount: float}>  $parts
     * @return list<array<string, mixed>>
     */
    private function structure(float $revenue, array $parts, ?int $units = null): array
    {
        $positiveTotal = array_sum(array_map(static fn (array $part): float => max(0.0, $part['amount']), $parts));
        $rows = [];

        foreach ($parts as $part) {
            $amount = (float) $part['amount'];
            $percent = $revenue > 0 ? round($amount / $revenue * 100, 1) : 0.0;
            $color = $part['key'] === 'profit'
                ? ($amount >= 0 ? self::COLORS['profit'] : self::COLORS['loss'])
                : self::COLORS[$part['key']];
            $rows[] = [
                'key' => $part['key'],
                'label' => __('mypolka.cabinet.unit_economics.structure.'.$part['key']),
                'amount' => Format::currency($amount),
                'amount_raw' => round($amount, 2),
                'amount_unit' => $units !== null ? Format::currency($units > 0 ? $amount / $units : 0) : null,
                'percent' => $percent,
                'percent_formatted' => Format::percent($percent, 1),
                'width' => $positiveTotal > 0 ? round(max(0.0, $amount) / $positiveTotal * 100, 2) : 0.0,
                'color' => $color,
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, int|float>  $metric
     * @return array{bars: list<array<string, mixed>>, baseline: float}
     */
    private function waterfall(array $metric, float $profit, bool $perUnit): array
    {
        $divisor = $perUnit ? max(1, (int) $metric['units']) : 1;
        $steps = [
            [
                'key' => 'revenue',
                'value' => $metric['revenue'] / $divisor,
                'kind' => 'total',
                'color' => self::COLORS['revenue'],
                'display' => Format::currency($metric['revenue'] / $divisor),
            ],
        ];

        foreach (['cost' => 'cogs', 'commission' => 'commission', 'logistics' => 'logistics', 'storage' => 'storage', 'ads' => 'ads', 'tax' => 'tax'] as $key => $field) {
            $steps[] = [
                'key' => $key,
                'value' => -$metric[$field] / $divisor,
                'kind' => 'delta',
                'color' => self::COLORS[$key],
                'display' => Format::currency($metric[$field] / $divisor),
            ];
        }

        $steps[] = [
            'key' => 'profit',
            'value' => $profit / $divisor,
            'kind' => 'total',
            'color' => $profit >= 0 ? self::COLORS['profit'] : self::COLORS['loss'],
            'display' => Format::currency($profit / $divisor),
        ];

        $bars = [];
        $cumulative = 0.0;
        $max = 0.0;
        $min = 0.0;

        foreach ($steps as $index => $step) {
            $value = (float) $step['value'];

            if ($step['kind'] === 'total') {
                $start = min(0.0, $value);
                $end = max(0.0, $value);

                if ($index === 0) {
                    $cumulative = $value;
                }
            } else {
                $start = $cumulative;
                $end = $cumulative + $value;
                $cumulative = $end;
            }

            $max = max($max, $start, $end);
            $min = min($min, $start, $end);
            $bars[] = [
                'key' => $step['key'],
                'label' => __('mypolka.cabinet.unit_economics.steps.'.$step['key']),
                'display' => $step['display'],
                'kind' => $step['kind'],
                'start' => $start,
                'end' => $end,
                'color' => $step['color'],
            ];
        }

        $range = max($max - $min, 1.0);
        $baseline = round(($max - 0) / $range * 100, 2);

        foreach ($bars as &$bar) {
            $bar['top'] = round(($max - max($bar['start'], $bar['end'])) / $range * 100, 2);
            $bar['height'] = round(max(2.0, abs($bar['end'] - $bar['start']) / $range * 100), 2);
            unset($bar['start'], $bar['end']);
        }
        unset($bar);

        return ['bars' => $bars, 'baseline' => $baseline];
    }

    /**
     * @param  array<string, mixed>  $listing
     * @param  array<string, int|float>  $metric
     * @return list<array<string, mixed>>
     */
    private function scenarios(array $listing, array $metric, float $profit, float $averagePrice, int $units): array
    {
        $safeUnits = max(1, $units);
        $unitCost = $metric['cogs'] / $safeUnits;
        $unitLogistics = $metric['logistics'] / $safeUnits;
        $baseAds = $metric['ads'] / $safeUnits;
        $commissionRate = $this->data->commissionRate($listing['marketplace']);
        $storageRate = $this->analytics->storageRate();
        $taxRate = $this->analytics->taxRate();

        $calcProfit = static fn (float $price, float $ads): float => $price
            - $unitCost
            - $unitLogistics
            - $price * $commissionRate
            - $price * $storageRate
            - $price * $taxRate
            - $ads;

        $baseProfit = $profit / $safeUnits;
        $rows = [
            [
                'key' => 'base',
                'label' => __('mypolka.cabinet.unit_economics.scenarios.base.label'),
                'hint' => __('mypolka.cabinet.unit_economics.scenarios.base.hint', [
                    'price' => Format::currency($averagePrice),
                    'drr' => Format::percent(($baseAds / max($averagePrice, 1)) * 100, 1),
                ]),
                'profit' => Format::currency($baseProfit),
                'delta' => null,
                'delta_tone' => 'gray',
                'profit_raw' => round($baseProfit, 2),
                'delta_raw' => 0.0,
            ],
        ];

        $variants = [
            [
                'key' => 'drr',
                'price' => $averagePrice,
                'ads' => $averagePrice * 0.05,
                'hint' => __('mypolka.cabinet.unit_economics.scenarios.drr.hint'),
            ],
            [
                'key' => 'price_up',
                'price' => $averagePrice * 1.05,
                'ads' => $baseAds,
                'hint' => __('mypolka.cabinet.unit_economics.scenarios.price_up.hint', [
                    'price' => Format::currency($averagePrice * 1.05),
                ]),
            ],
            [
                'key' => 'price_down',
                'price' => $averagePrice * 0.93,
                'ads' => $baseAds,
                'hint' => __('mypolka.cabinet.unit_economics.scenarios.price_down.hint', [
                    'price' => Format::currency($averagePrice * 0.93),
                ]),
            ],
        ];

        foreach ($variants as $variant) {
            $variantProfit = $calcProfit($variant['price'], $variant['ads']);
            $delta = $variantProfit - $baseProfit;

            $rows[] = [
                'key' => $variant['key'],
                'label' => __('mypolka.cabinet.unit_economics.scenarios.'.$variant['key'].'.label'),
                'hint' => $variant['hint'],
                'profit' => Format::currency($variantProfit),
                'delta' => $delta === 0.0 ? null : ($delta > 0 ? '+' : '').Format::currency($delta),
                'delta_tone' => $delta > 0 ? 'green' : ($delta < 0 ? 'red' : 'gray'),
                'profit_raw' => round($variantProfit, 2),
                'delta_raw' => round($delta, 2),
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, int|float>  $totals
     * @return list<array<string, mixed>>
     */
    private function potential(array $totals, float $revenue): array
    {
        $rows = [];
        $ads = (float) $totals['ads'];
        $targetAds = $revenue * 0.10;
        $drrGain = $ads - $targetAds;

        if ($drrGain > 0) {
            $rows[] = [
                'key' => 'drr',
                'label' => __('mypolka.cabinet.unit_economics.potential.drr.label'),
                'hint' => __('mypolka.cabinet.unit_economics.potential.drr.hint'),
                'delta' => '+'.Format::currency($drrGain),
            ];
        }

        $priceGain = ($revenue - (float) $totals['commission'] - (float) $totals['tax']) * 0.05;

        if ($priceGain > 0) {
            $rows[] = [
                'key' => 'price',
                'label' => __('mypolka.cabinet.unit_economics.potential.price.label'),
                'hint' => __('mypolka.cabinet.unit_economics.potential.price.hint'),
                'delta' => '+'.Format::currency($priceGain),
            ];
        }

        $costGain = (float) $totals['cogs'] * 0.05;

        if ($costGain > 0) {
            $rows[] = [
                'key' => 'cost',
                'label' => __('mypolka.cabinet.unit_economics.potential.cost.label'),
                'hint' => __('mypolka.cabinet.unit_economics.potential.cost.hint'),
                'delta' => '+'.Format::currency($costGain),
            ];
        }

        return $rows;
    }
}
