<?php

namespace App\Services\Cabinet;

use App\Models\Seller;
use App\Support\Cabinet\CabinetPeriod;
use App\Support\Format;
use Carbon\CarbonInterface;

/**
 * Builds the filtered seller overview payload.
 */
class OverviewService
{
    public function __construct(private readonly CabinetAnalyticsService $analytics) {}

    /**
     * @return array<string, mixed>
     */
    public function build(Seller $seller, CabinetPeriod $period, ?string $marketplace): array
    {
        $core = $this->core($seller, $period, $marketplace);
        $widgets = $this->widgets($seller, $period, $marketplace);

        return [
            'data' => array_merge($core['data'], $widgets['data']),
            'meta' => $core['meta'],
        ];
    }

    /**
     * The fast part of the overview. It renders the KPI row, chart and change
     * feed before the heavier secondary widgets are requested.
     *
     * @return array<string, mixed>
     */
    public function core(Seller $seller, CabinetPeriod $period, ?string $marketplace): array
    {
        $comparison = $this->analytics->comparison($seller, $period, $marketplace);
        $currentTotals = $comparison['current']['totals'];
        $previousTotals = $comparison['previous']['totals'];

        return [
            'data' => [
                'metrics' => $this->metrics($currentTotals, $previousTotals),
                'revenue_chart' => $this->revenueChart($comparison, $period),
                'change_feed' => $this->changeFeed($currentTotals, $previousTotals),
            ],
            'meta' => $this->meta($period, $marketplace, $comparison),
        ];
    }

    /**
     * Secondary overview widgets. The comparison aggregates are shared with
     * the core request through the persistent analytics cache.
     *
     * @return array<string, mixed>
     */
    public function widgets(Seller $seller, CabinetPeriod $period, ?string $marketplace): array
    {
        $comparison = $this->analytics->comparison($seller, $period, $marketplace);
        $currentTotals = $comparison['current']['totals'];
        $from = $comparison['from'];
        $to = $comparison['to'];
        $stockRows = $this->analytics->stockRows($seller, $period, $marketplace);

        $channels = $this->analytics->channelBreakdown($seller, $from, $to, $marketplace);
        $accounts = $this->analytics->accountBreakdown($seller, $from, $to, $marketplace);
        $abc = $this->analytics->abcAnalysis($seller, $from, $to, $marketplace);
        $topProducts = $this->analytics->topProducts($seller, $from, $to, $marketplace);
        $structure = $this->analytics->revenueStructure($seller, $from, $to, $marketplace);

        return [
            'data' => [
                'attention' => $this->attention($stockRows),
                'channels' => $this->channels($channels),
                'ads' => $this->ads($currentTotals),
                'stocks' => $this->stocks($stockRows),
                'abc' => $this->abc($abc),
                'top_products' => $this->topProducts($topProducts),
                'revenue_structure' => $this->revenueStructure($structure),
                'stores' => [
                    'accounts_count' => $accounts['accounts_count'],
                    'rows' => $this->stores($accounts['rows']),
                ],
            ],
            'meta' => $this->meta($period, $marketplace, $comparison),
        ];
    }

    /**
     * @param  array<string, mixed>  $comparison
     * @return array<string, mixed>
     */
    private function meta(CabinetPeriod $period, ?string $marketplace, array $comparison): array
    {
        $from = $comparison['from'];
        $to = $comparison['to'];

        return [
            'period' => $period->value,
            'period_label' => $period->label(),
            'marketplace' => $marketplace,
            'marketplace_label' => $marketplace
                ? __(config('marketplaces.'.$marketplace.'.label'))
                : null,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'previous_from' => $comparison['previous_from']->toDateString(),
            'previous_to' => $comparison['previous_to']->toDateString(),
            'locale' => str_replace('_', '-', app()->getLocale()),
            'granularity' => $period->granularity(),
        ];
    }

    /**
     * @param  array<string, float|int>  $current
     * @param  array<string, float|int>  $previous
     * @return array<string, array<string, mixed>>
     */
    private function metrics(array $current, array $previous): array
    {
        return [
            'revenue' => $this->metric(
                Format::currency($current['revenue']),
                $current['revenue'],
                $previous['revenue'],
                __('mypolka.dashboard.overview.meta.revenue', [
                    'orders' => Format::number($current['orders']),
                    'margin' => Format::percent($current['margin']),
                ]),
            ),
            'orders' => $this->metric(
                Format::number($current['orders']),
                $current['orders'],
                $previous['orders'],
                __('mypolka.dashboard.overview.meta.orders', [
                    'average' => Format::currency($current['average']),
                ]),
            ),
            'average' => $this->metric(
                Format::currency($current['average']),
                $current['average'],
                $previous['average'],
                __('mypolka.dashboard.overview.meta.average', [
                    'margin' => Format::percent($current['margin']),
                    'buyout' => Format::percent($current['buyout']),
                ]),
            ),
            'net_profit' => $this->metric(
                Format::currency($current['net_profit']),
                $current['net_profit'],
                $previous['net_profit'],
                __('mypolka.dashboard.overview.meta.net_profit', [
                    'margin' => Format::percent($current['margin']),
                    'drr' => Format::percent($current['drr']),
                ]),
            ),
        ];
    }

    /**
     * @return array{value: string, raw: float|int, change: ?string, direction: string, meta: string}
     */
    private function metric(string $value, float|int $current, float|int $previous, string $meta): array
    {
        $percent = $this->deltaPercent($current, $previous);

        return [
            'value' => $value,
            'raw' => $current,
            'change' => $percent === null ? null : Format::percent(abs($percent)),
            'direction' => ($percent ?? 0) >= 0 ? 'up' : 'down',
            'meta' => $meta,
        ];
    }

    private function deltaPercent(float|int $current, float|int $previous): ?float
    {
        if ($previous == 0) {
            if ($current == 0) {
                return null;
            }

            return $current > 0 ? 100.0 : -100.0;
        }

        return ($current - $previous) / abs($previous) * 100;
    }

    /**
     * @param  array<string, mixed>  $comparison
     * @return array<string, mixed>
     */
    private function revenueChart(array $comparison, CabinetPeriod $period): array
    {
        $current = $comparison['current'];
        $previous = $comparison['previous'];
        $from = $comparison['from'];
        $to = $comparison['to'];
        $previousFrom = $comparison['previous_from'];
        $previousTo = $comparison['previous_to'];
        $hourly = $period->isHourly();

        if ($hourly) {
            $categories = [];

            for ($hour = 0; $hour < 24; $hour++) {
                $categories[] = sprintf('%02d:00', $hour);
            }

            $currentRevenue = $this->hourlyValues($current, $from->toDateString(), 'revenue');
            $currentProfit = $this->hourlyValues($current, $from->toDateString(), 'net_profit');
            $previousRevenue = $this->hourlyValues($previous, $previousFrom->toDateString(), 'revenue');
            $previousProfit = $this->hourlyValues($previous, $previousFrom->toDateString(), 'net_profit');
        } else {
            $categories = [];
            $cursor = $from->startOfDay();
            $last = $to->startOfDay();

            while ($cursor->lte($last)) {
                $categories[] = Format::dayMonth($cursor);
                $cursor = $cursor->addDay();
            }

            $currentRevenue = $this->dailyValues($current, $from, $to, 'revenue');
            $currentProfit = $this->dailyValues($current, $from, $to, 'net_profit');
            $previousRevenue = $this->dailyValues($previous, $previousFrom, $previousTo, 'revenue');
            $previousProfit = $this->dailyValues($previous, $previousFrom, $previousTo, 'net_profit');
        }

        $hasData = array_sum($currentRevenue) > 0
            || array_sum($currentProfit) != 0
            || array_sum($previousRevenue) > 0
            || array_sum($previousProfit) != 0;

        return [
            'categories' => $categories,
            'current' => [
                'revenue' => $currentRevenue,
                'profit' => $currentProfit,
            ],
            'previous' => [
                'revenue' => $previousRevenue,
                'profit' => $previousProfit,
            ],
            'labels' => [
                'revenue' => __('mypolka.dashboard.overview.chart.revenue'),
                'profit' => __('mypolka.dashboard.overview.chart.profit'),
                'previous' => __('mypolka.dashboard.overview.chart.previous'),
            ],
            'locale' => str_replace('_', '-', app()->getLocale()),
            'granularity' => $hourly ? 'hour' : 'day',
            'has_data' => $hasData,
        ];
    }

    /**
     * @return list<float>
     */
    private function dailyValues(array $aggregate, CarbonInterface $start, CarbonInterface $end, string $field): array
    {
        $values = [];
        $cursor = $start->startOfDay();
        $last = $end->startOfDay();

        while ($cursor->lte($last)) {
            $values[] = (float) ($aggregate['daily'][$cursor->toDateString()][$field] ?? 0.0);
            $cursor = $cursor->addDay();
        }

        return $values;
    }

    /**
     * @return list<float>
     */
    private function hourlyValues(array $aggregate, string $date, string $field): array
    {
        $values = [];

        for ($hour = 0; $hour < 24; $hour++) {
            $key = $date.' '.sprintf('%02d', $hour);
            $values[] = (float) ($aggregate['hourly'][$key][$field] ?? 0.0);
        }

        return $values;
    }

    /**
     * @param  list<array<string, mixed>>  $stockRows
     * @return array{total: int, items: list<array<string, mixed>>}
     */
    private function attention(array $stockRows): array
    {
        $alerts = [];

        foreach ($stockRows as $row) {
            $days = $row['days_of_stock_raw'];

            if ($days === null || $days >= (int) config('cabinet.stock.low_days', 7)) {
                continue;
            }

            $available = (int) $row['available_raw'];
            $alerts[] = [
                'severity' => $days < (int) config('cabinet.stock.critical_days', 3) ? 'critical' : 'warning',
                'title' => __('mypolka.dashboard.overview.attention.stock_title', [
                    'product' => $row['name'],
                    'days' => Format::number((int) round($days)),
                ]),
                'description' => __('mypolka.dashboard.overview.attention.stock_description', [
                    'warehouse' => $row['warehouse']['name'],
                    'available' => Format::number($available).' '.__('mypolka.cabinet.units.pcs'),
                ]),
                'action_label' => __('mypolka.dashboard.overview.attention.open'),
                'action_url' => route('stocks.index'),
            ];
        }

        usort($alerts, function (array $a, array $b): int {
            $rank = ['critical' => 0, 'warning' => 1];

            return [$rank[$a['severity']], $a['title']] <=> [$rank[$b['severity']], $b['title']];
        });

        return [
            'total' => count($alerts),
            'items' => array_slice($alerts, 0, 3),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $channels
     * @return array<string, mixed>
     */
    private function channels(array $channels): array
    {
        $total = array_sum(array_column($channels, 'revenue'));

        return [
            'total' => Format::currency($total),
            'total_raw' => $total,
            'segments' => array_map(fn (array $channel): array => [
                'key' => $channel['code'],
                'label' => $channel['label'],
                'short_label' => $channel['short_label'],
                'dot_class' => $channel['dot_class'],
                'color' => $channel['color'],
                'revenue' => Format::currency($channel['revenue']),
                'revenue_raw' => $channel['revenue'],
                'profit' => Format::currency($channel['profit']),
                'percent' => $channel['percent'],
                'percent_formatted' => Format::percent($channel['percent']),
            ], $channels),
        ];
    }

    /**
     * @param  array<string, float|int>  $totals
     * @return array<string, mixed>
     */
    private function ads(array $totals): array
    {
        $drr = (float) $totals['drr'];
        $threshold = (float) config('cabinet.overview.ads_threshold', 25.0);
        $warningThreshold = (float) config('cabinet.overview.ads_warning_threshold', 15.0);
        $tone = $drr > $threshold ? 'red' : ($drr > $warningThreshold ? 'amber' : 'green');

        return [
            'spend' => Format::currency((float) $totals['ads']),
            'spend_raw' => (float) $totals['ads'],
            'drr' => Format::percent($drr),
            'drr_raw' => $drr,
            'threshold' => $threshold,
            'tone' => $tone,
            'gauge_percent' => round(min(100, max(0, $drr / $threshold * 100)), 1),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $stockRows
     * @return array<string, mixed>
     */
    private function stocks(array $stockRows): array
    {
        $summary = $this->analytics->stockSummary($stockRows);

        return [
            'available' => Format::number($summary['available']).' '.__('mypolka.cabinet.units.pcs'),
            'available_raw' => $summary['available'],
            'in_transit' => Format::number($summary['in_transit']).' '.__('mypolka.cabinet.units.pcs'),
            'in_transit_raw' => $summary['in_transit'],
            'deficit' => Format::number($summary['deficit']),
            'deficit_raw' => $summary['deficit'],
            'average_days' => Format::number($summary['average_days']).' '.__('mypolka.cabinet.units.days'),
            'average_days_raw' => $summary['average_days'],
        ];
    }

    /**
     * @param  array<string, mixed>  $abc
     * @return array<string, mixed>
     */
    private function abc(array $abc): array
    {
        $groups = [];

        foreach (['a', 'b', 'c'] as $key) {
            $groups[$key] = [
                'count' => Format::number($abc[$key]['count']),
                'count_raw' => $abc[$key]['count'],
                'share' => $abc[$key]['share'],
                'share_formatted' => Format::percent($abc[$key]['share']),
            ];
        }

        return [
            'a' => $groups['a'],
            'b' => $groups['b'],
            'c' => $groups['c'],
            'total' => Format::currency($abc['total']),
            'top' => array_map(fn (array $item): array => [
                'name' => $item['name'],
                'short_label' => $item['short_label'],
                'share' => $item['share'],
                'share_formatted' => Format::percent($item['share']),
            ], $abc['top']),
        ];
    }

    /**
     * @param  array<string, float|int>  $current
     * @param  array<string, float|int>  $previous
     * @return list<array<string, string>>
     */
    private function changeFeed(array $current, array $previous): array
    {
        $marginDelta = round((float) $current['margin'] - (float) $previous['margin'], 1);
        $drrDelta = round((float) $current['drr'] - (float) $previous['drr'], 1);

        return [
            $this->feedItem(
                __('mypolka.dashboard.overview.feed.revenue'),
                __('mypolka.dashboard.overview.feed.vs_previous'),
                $this->signedPercent($this->deltaPercent($current['revenue'], $previous['revenue'])),
                (float) $current['revenue'] >= (float) $previous['revenue'] ? 'green' : 'red',
            ),
            $this->feedItem(
                __('mypolka.dashboard.overview.feed.net_profit'),
                __('mypolka.dashboard.overview.feed.vs_previous'),
                $this->signedPercent($this->deltaPercent($current['net_profit'], $previous['net_profit'])),
                (float) $current['net_profit'] >= (float) $previous['net_profit'] ? 'green' : 'red',
            ),
            $this->feedItem(
                __('mypolka.dashboard.overview.feed.margin'),
                __('mypolka.dashboard.overview.feed.current', ['value' => Format::percent($current['margin'])]),
                $this->signedPoints($marginDelta),
                $marginDelta >= 0 ? 'green' : 'red',
            ),
            $this->feedItem(
                __('mypolka.dashboard.overview.feed.drr'),
                __('mypolka.dashboard.overview.feed.current', ['value' => Format::percent($current['drr'])]),
                $this->signedPoints($drrDelta),
                $drrDelta <= 0 ? 'green' : 'red',
            ),
        ];
    }

    /**
     * @return array{title: string, hint: string, delta: string, tone: string}
     */
    private function feedItem(string $title, string $hint, string $delta, string $tone): array
    {
        return compact('title', 'hint', 'delta', 'tone');
    }

    private function signedPercent(?float $value): string
    {
        if ($value === null) {
            return Format::percent(0.0, 1, true);
        }

        return Format::percent($value, 1, true);
    }

    private function signedPoints(float $value): string
    {
        $sign = $value > 0 ? '+' : ($value < 0 ? '−' : '');

        return $sign.Format::number(abs($value), 1).' '.__('mypolka.cabinet.units.percentage_points');
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function topProducts(array $rows): array
    {
        return array_map(fn (array $row): array => [
            'id' => $row['id'],
            'name' => $row['name'],
            'sku' => $row['sku'],
            'initials' => $row['initials'],
            'has_photo' => $row['has_photo'],
            'marketplace' => $row['marketplace'],
            'revenue' => Format::currency($row['revenue']),
            'revenue_raw' => $row['revenue'],
            'units' => Format::number($row['units']),
            'units_raw' => $row['units'],
            'margin' => Format::percent($row['margin'], 1),
            'margin_raw' => $row['margin'],
            'drr' => Format::percent($row['drr'], 1),
            'stock_days' => $row['stock_days'] !== null
                ? Format::number($row['stock_days']).' '.__('mypolka.cabinet.units.days')
                : null,
            'stock_tone' => $row['stock_tone'],
            'stock_width' => $row['stock_width'],
        ], $rows);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function revenueStructure(array $rows): array
    {
        $total = array_sum(array_column($rows, 'revenue'));

        return [
            'total' => Format::currency($total),
            'total_raw' => $total,
            'segments' => array_map(fn (array $row): array => [
                'key' => $row['key'],
                'label' => $row['label'],
                'value' => Format::currency($row['revenue']),
                'value_raw' => $row['revenue'],
                'percent' => $row['percent'],
                'percent_formatted' => Format::percent($row['percent']),
                'color' => $row['color'],
            ], $rows),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function stores(array $rows): array
    {
        return array_map(fn (array $row): array => [
            'id' => $row['id'],
            'name' => $row['name'],
            'code' => $row['code'],
            'dot_class' => $row['dot_class'],
            'revenue' => Format::currency($row['revenue']),
            'revenue_raw' => $row['revenue'],
            'profit' => Format::currency($row['profit']),
            'profit_raw' => $row['profit'],
            'margin' => Format::percent($row['margin']),
            'share' => $row['share'],
            'share_formatted' => Format::percent($row['share']),
        ], $rows);
    }
}
