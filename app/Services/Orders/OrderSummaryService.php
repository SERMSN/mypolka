<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Models\Seller;
use App\Services\Subscriptions\ProductAccessService;
use App\Support\Cabinet\CabinetPeriod;
use App\Support\Format;

/**
 * Builds the order-page KPI cards for the selected period and marketplace.
 */
class OrderSummaryService
{
    private const LOST_STATUSES = ['cancelled', 'returned'];

    public function __construct(private readonly ProductAccessService $products) {}

    /**
     * @return array<string, mixed>
     */
    public function insights(Seller $seller, CabinetPeriod $period, ?string $marketplace): array
    {
        $range = $period->range();
        $access = $this->products->forSeller($seller);

        $query = fn () => $this->products->scopeOrderQuery(
            $seller->orderQuery()
                ->whereBetween('ordered_at', $range)
                ->when($marketplace, fn ($query) => $query->where('marketplace', $marketplace)),
            $access,
        );

        $totalOrders = $query()->count();
        $billableOrders = $query()->billable()->count();
        $revenue = (float) $query()->billable()->sum('total');
        $cancelledReturned = $query()->whereIn('status', self::LOST_STATUSES)->count();
        $cancelledShare = $totalOrders > 0 ? round($cancelledReturned / $totalOrders * 100, 1) : 0.0;
        $average = $billableOrders > 0 ? $revenue / $billableOrders : 0.0;

        return [
            'cards' => [
                [
                    'key' => 'orders',
                    'icon' => 'box',
                    'label' => __('mypolka.cabinet.orders.cards.orders'),
                    'value' => Format::number($totalOrders),
                    'hint' => __('mypolka.cabinet.orders.cards.orders_hint'),
                    'tone' => null,
                ],
                [
                    'key' => 'revenue',
                    'icon' => 'wallet',
                    'label' => __('mypolka.cabinet.orders.cards.revenue'),
                    'value' => Format::currency($revenue),
                    'hint' => __('mypolka.cabinet.orders.cards.revenue_hint'),
                    'tone' => null,
                ],
                [
                    'key' => 'average',
                    'icon' => 'target',
                    'label' => __('mypolka.cabinet.orders.cards.average'),
                    'value' => Format::currency($average),
                    'hint' => __('mypolka.cabinet.orders.cards.average_hint'),
                    'tone' => null,
                ],
                [
                    'key' => 'cancelled_returned',
                    'icon' => 'alert-triangle',
                    'label' => __('mypolka.cabinet.orders.cards.cancelled_returned'),
                    'value' => Format::number($cancelledReturned),
                    'hint' => __('mypolka.cabinet.orders.cards.cancelled_returned_hint', [
                        'percent' => Format::percent($cancelledShare),
                    ]),
                    'tone' => $cancelledReturned > 0 ? 'red' : null,
                ],
            ],
            'totals' => [
                'orders' => $totalOrders,
                'billable_orders' => $billableOrders,
                'revenue' => round($revenue, 2),
                'average' => round($average, 2),
                'cancelled_returned' => $cancelledReturned,
                'cancelled_returned_share' => $cancelledShare,
            ],
        ];
    }
}
