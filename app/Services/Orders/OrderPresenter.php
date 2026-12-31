<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Services\Subscriptions\ProductAccessService;
use App\Support\Format;
use App\Support\Ui\BadgeVariants;

/**
 * Shared JSON shape for order rows rendered by the seller cabinet.
 */
class OrderPresenter
{
    public function __construct(private readonly ProductAccessService $products) {}

    /**
     * @return array<string, mixed>
     */
    public function present(Order $order): array
    {
        $items = $order->items;
        $access = $order->seller !== null ? $this->products->forSeller($order->seller) : null;

        if ($access?->hasLocked()) {
            $items = $items
                ->filter(fn ($item): bool => $item->sku !== null
                    && $item->sku !== ''
                    && $access->allows($order->marketplace.':'.$item->sku))
                ->values();
        }

        $firstItem = $items->first();
        $more = max(0, $items->count() - 1);

        return [
            'id' => $order->id,
            'number' => $order->order_number,
            'external_number' => $order->external_order_number,
            'customer' => $order->customer_name ?: '—',
            'date' => Format::date($order->ordered_at),
            'date_time' => Format::dateTime($order->ordered_at),
            'marketplace' => [
                'key' => $order->marketplace,
                'label' => $order->marketplaceLabel(),
                'dot_class' => config('marketplaces.'.$order->marketplace.'.dot_class'),
            ],
            'product' => $firstItem?->product_name,
            'more' => $more > 0
                ? __('mypolka.dashboard.orders.more', ['count' => Format::number($more)])
                : null,
            'items_count' => Format::number((int) $order->items_count),
            'total' => Format::currency((float) $order->total),
            'status' => [
                'key' => $order->status,
                'label' => $order->statusLabel(),
                'badge_class' => BadgeVariants::classes('light', $order->statusBadgeColor(), 'sm'),
            ],
        ];
    }
}
