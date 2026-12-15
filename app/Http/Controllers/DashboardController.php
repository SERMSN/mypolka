<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $seller = $request->user()->ensureSeller();

        $now = now();
        $currentStart = $now->copy()->subDays(29)->startOfDay();
        $previousStart = $now->copy()->subDays(59)->startOfDay();
        $previousEnd = $now->copy()->subDays(30)->endOfDay();

        $current = $this->periodMetrics($seller, $currentStart, $now);
        $previous = $this->periodMetrics($seller, $previousStart, $previousEnd);

        $metrics = [
            'revenue' => [
                'value' => Format::currency($current['revenue']),
                ...$this->change($current['revenue'], $previous['revenue']),
            ],
            'orders' => [
                'value' => Format::number($current['orders']),
                ...$this->change($current['orders'], $previous['orders']),
            ],
            'average' => [
                'value' => Format::currency($current['average']),
                ...$this->change($current['average'], $previous['average']),
            ],
            'units' => [
                'value' => Format::number($current['units']),
                ...$this->change($current['units'], $previous['units']),
            ],
        ];

        return view('pages.dashboard', [
            'title' => __('mypolka.meta.dashboard.title'),
            'seller' => $seller,
            'metrics' => $metrics,
            'revenueChart' => $this->revenueChart($seller),
            'marketplaceChart' => $this->marketplaceChart($seller),
            'recentOrders' => $seller->orders()
                ->with('items')
                ->orderByDesc('ordered_at')
                ->orderByDesc('id')
                ->limit(Order::DEFAULT_PER_PAGE)
                ->get(),
        ]);
    }

    /**
     * Key business metrics for a date range.
     *
     * @return array{revenue: float, orders: int, units: int, average: float}
     */
    private function periodMetrics($seller, $start, $end): array
    {
        $query = $seller->orders()
            ->whereIn('status', Order::BILLABLE_STATUSES)
            ->whereBetween('ordered_at', [$start, $end]);

        $revenue = (float) (clone $query)->sum('total');
        $orders = (clone $query)->count();
        $units = (int) (clone $query)->sum('items_count');

        return [
            'revenue' => $revenue,
            'orders' => $orders,
            'units' => $units,
            'average' => $orders > 0 ? $revenue / $orders : 0.0,
        ];
    }

    /**
     * @return array{change: ?string, direction: string}
     */
    private function change(float|int $current, float|int $previous): array
    {
        if ($previous > 0) {
            $percent = (($current - $previous) / $previous) * 100;
        } elseif ($current > 0) {
            $percent = 100.0;
        } else {
            return ['change' => null, 'direction' => 'up'];
        }

        return [
            'change' => Format::percent(abs($percent)),
            'direction' => $percent >= 0 ? 'up' : 'down',
        ];
    }

    /**
     * @return array{categories: list<string>, data: list<float>, seriesName: string}
     */
    private function revenueChart($seller): array
    {
        $startMonth = now()->startOfMonth()->subMonths(5);

        $totals = $seller->orders()
            ->whereIn('status', Order::BILLABLE_STATUSES)
            ->where('ordered_at', '>=', $startMonth)
            ->get(['total', 'ordered_at'])
            ->groupBy(fn (Order $order) => $order->ordered_at->format('Y-m'))
            ->map(fn ($orders) => (float) $orders->sum('total'));

        $categories = [];
        $data = [];

        for ($i = 0; $i < 6; $i++) {
            $month = $startMonth->copy()->addMonths($i);
            $categories[] = Format::month($month);
            $data[] = round((float) ($totals[$month->format('Y-m')] ?? 0), 2);
        }

        return [
            'categories' => $categories,
            'data' => $data,
            'seriesName' => __('mypolka.dashboard.charts.revenue.series'),
            'locale' => str_replace('_', '-', app()->getLocale()),
        ];
    }

    /**
     * @return array{labels: list<string>, series: list<float>, seriesName: string}
     */
    private function marketplaceChart($seller): array
    {
        $totals = $seller->orders()
            ->whereIn('status', Order::BILLABLE_STATUSES)
            ->selectRaw('marketplace, SUM(total) as revenue')
            ->groupBy('marketplace')
            ->pluck('revenue', 'marketplace');

        $labels = [];
        $series = [];
        $colors = [];

        foreach (config('marketplaces') as $key => $marketplace) {
            $value = (float) ($totals[$key] ?? 0);

            if ($value > 0) {
                $labels[] = __($marketplace['label']);
                $series[] = round($value, 2);
                $colors[] = $marketplace['color'];
            }
        }

        return [
            'labels' => $labels,
            'series' => $series,
            'colors' => $colors,
            'seriesName' => __('mypolka.dashboard.charts.marketplaces.series'),
            'locale' => str_replace('_', '-', app()->getLocale()),
        ];
    }

}
