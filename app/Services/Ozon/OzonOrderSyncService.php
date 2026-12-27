<?php

namespace App\Services\Ozon;

use App\Models\Order;
use App\Models\Seller;
use App\Models\SyncRun;
use App\Services\Sync\SyncRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Loads Ozon FBS and FBO postings into the orders table.
 *
 * Each posting is stored as one order row. The posting number is kept in
 * orders.order_number; the Ozon order number is kept in external_order_number.
 */
class OzonOrderSyncService
{
    private const PAGE_SIZE = 100;

    /**
     * @return array{records: int, synced_at: string}
     */
    public function sync(Seller $store, ?SyncRecorder $recorder = null): array
    {
        if ($store->marketplace !== 'ozon' || $store->data_source !== 'ozon') {
            throw new OzonApiException(0, __('mypolka.stores.syncCatalog.unsupported'));
        }

        if (blank($store->client_id) || blank($store->api_key)) {
            throw new OzonApiException(0, __('mypolka.stores.connection.missingCredentials'));
        }

        $client = new OzonClient($store, null, $recorder);
        $lastRun = $recorder?->isReconciliation()
            ? null
            : SyncRun::query()
                ->where('seller_id', $store->id)
                ->where('type', 'orders')
                ->where('status', SyncRun::STATUS_SUCCESS)
                ->latest('finished_at')
                ->first();
        $lookback = max(1, (int) config('ozon.sync.types.orders.lookback_days', 365));
        $since = $lastRun?->finished_at !== null
            ? CarbonImmutable::instance($lastRun->finished_at)->subDay()
            : CarbonImmutable::now()->subDays($lookback)->startOfDay();
        $to = CarbonImmutable::now()->utc();
        $filters = [
            [
                'since' => $since->utc()->toIso8601String(),
                'to' => $to->toIso8601String(),
            ],
        ];

        if ($lastRun !== null) {
            $filters[] = [
                'last_changed_status_date' => [
                    'from' => $since->utc()->toIso8601String(),
                    'to' => $to->toIso8601String(),
                ],
            ];
        }

        $now = CarbonImmutable::now();
        $seen = [];
        $records = 0;
        $successfulCalls = 0;
        $firstException = null;

        foreach (['fbs', 'fbo'] as $scheme) {
            foreach ($filters as $filter) {
                try {
                    $cursor = null;
                    $pages = 0;

                    do {
                        $result = $client->postings(
                            $scheme,
                            $filter,
                            ['financial_data' => true, 'analytics_data' => true],
                            self::PAGE_SIZE,
                            $cursor,
                        );
                        $cursor = $result['cursor'];

                        foreach ($result['postings'] as $posting) {
                            if (! is_array($posting)) {
                                continue;
                            }

                            $postingNumber = (string) ($posting['posting_number'] ?? '');

                            if ($postingNumber === '' || isset($seen[$postingNumber])) {
                                continue;
                            }

                            $this->upsertPosting($store, $posting, $scheme, $now);
                            $seen[$postingNumber] = true;
                            $records++;
                        }

                        $recorder?->progress($cursor !== '' ? $cursor : null, $records);
                        $pages++;
                    } while ($cursor !== '' && $pages < 1000);

                    $successfulCalls++;
                } catch (OzonApiException $exception) {
                    $firstException ??= $exception;
                }
            }
        }

        if ($successfulCalls === 0 && $firstException !== null) {
            throw $firstException;
        }

        return [
            'records' => $records,
            'synced_at' => $now->toDateTimeString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $posting
     */
    private function upsertPosting(
        Seller $store,
        array $posting,
        string $requestedScheme,
        CarbonImmutable $now,
    ): void {
        $postingNumber = (string) ($posting['posting_number'] ?? '');
        $orderedAtValue = $posting['in_process_at'] ?? $posting['created_at'] ?? null;

        if ($postingNumber === '' || blank($orderedAtValue)) {
            return;
        }

        $orderedAt = CarbonImmutable::parse($orderedAtValue);
        $items = $this->items($posting);
        $total = 0.0;
        $itemsCount = 0;

        foreach ($items as $item) {
            $total += (float) $item['price'] * (int) $item['quantity'];
            $itemsCount += (int) $item['quantity'];
        }

        $status = $this->normalizeStatus((string) ($posting['status'] ?? ''));
        $scheme = strtolower((string) ($posting['delivery_schema'] ?? $requestedScheme));
        $analytics = is_array($posting['analytics_data'] ?? null) ? $posting['analytics_data'] : null;
        $delivery = is_array($posting['delivery_method'] ?? null) ? $posting['delivery_method'] : null;
        $customerName = data_get($posting, 'customer.name');
        $customerName = is_string($customerName) && trim($customerName) !== '' ? trim($customerName) : null;
        $warehouse = $analytics['warehouse_name'] ?? $delivery['warehouse'] ?? null;
        $warehouseId = $analytics['warehouse_id'] ?? $delivery['warehouse_id'] ?? null;

        DB::transaction(function () use (
            $store,
            $posting,
            $postingNumber,
            $orderedAt,
            $items,
            $total,
            $itemsCount,
            $status,
            $scheme,
            $analytics,
            $delivery,
            $customerName,
            $warehouse,
            $warehouseId,
            $now,
        ): void {
            $existing = Order::query()
                ->where('seller_id', $store->id)
                ->where('marketplace', 'ozon')
                ->where('order_number', $postingNumber)
                ->first();

            if ($existing !== null && $existing->status === 'returned' && $status !== 'returned') {
                $status = 'returned';
            }

            $order = Order::query()->updateOrCreate(
                [
                    'seller_id' => $store->id,
                    'marketplace' => 'ozon',
                    'order_number' => $postingNumber,
                ],
                [
                    'external_order_number' => isset($posting['order_number'])
                        ? (string) $posting['order_number']
                        : null,
                    'external_order_id' => isset($posting['order_id'])
                        ? (string) $posting['order_id']
                        : null,
                    'customer_name' => $customerName,
                    'status' => $status,
                    'scheme' => $scheme,
                    'raw_status' => isset($posting['status']) ? (string) $posting['status'] : null,
                    'substatus' => isset($posting['substatus']) ? (string) $posting['substatus'] : null,
                    'delivery_method' => is_array($delivery) && isset($delivery['name'])
                        ? (string) $delivery['name']
                        : null,
                    'warehouse' => is_scalar($warehouse) ? (string) $warehouse : null,
                    'warehouse_id' => is_scalar($warehouseId) ? (string) $warehouseId : null,
                    'total' => round($total, 2),
                    'items_count' => $itemsCount,
                    'ordered_at' => $orderedAt,
                    'financial_data' => is_array($posting['financial_data'] ?? null)
                        ? $posting['financial_data']
                        : null,
                    'analytics_data' => $analytics,
                    'raw_payload' => $posting,
                    'synced_at' => $now,
                ],
            );

            $order->items()->delete();

            foreach ($items as $item) {
                $order->items()->create($item);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $posting
     * @return list<array<string, mixed>>
     */
    private function items(array $posting): array
    {
        $products = is_array($posting['products'] ?? null) ? $posting['products'] : [];
        $financialProducts = is_array($posting['financial_data']['products'] ?? null)
            ? $posting['financial_data']['products']
            : [];
        $financialByProduct = [];

        foreach ($financialProducts as $financial) {
            if (! is_array($financial)) {
                continue;
            }

            $productId = (string) ($financial['product_id'] ?? '');

            if ($productId !== '') {
                $financialByProduct[$productId] = $financial;
            }
        }

        $items = [];

        foreach ($products as $product) {
            if (! is_array($product)) {
                continue;
            }

            $sku = (string) ($product['sku'] ?? '');
            $offerId = (string) ($product['offer_id'] ?? '');
            $name = trim((string) ($product['name'] ?? ''));
            $quantity = max(1, (int) ($product['quantity'] ?? 1));
            $topPrice = $this->money($product['price'] ?? null);
            $financial = $financialByProduct[$sku] ?? null;
            $sellerPrice = is_array($financial) ? $this->number($financial['price'] ?? null) : null;
            $customerPrice = is_array($financial)
                ? $this->money($financial['customer_price'] ?? null)
                : null;
            $customerPrice ??= $topPrice;
            $commission = is_array($financial)
                ? $this->number(data_get($financial, 'commission.amount'))
                : null;
            $payout = is_array($financial) ? $this->number($financial['payout'] ?? null) : null;

            $items[] = [
                'product_name' => $name !== '' ? $name : ($offerId !== '' ? $offerId : $sku),
                'sku' => $sku !== '' ? $sku : null,
                'offer_id' => $offerId !== '' ? $offerId : null,
                'quantity' => $quantity,
                'price' => $sellerPrice ?? $topPrice ?? 0.0,
                'customer_price' => $customerPrice,
                'commission' => $commission !== null ? abs($commission) : null,
                'payout' => $payout,
            ];
        }

        if ($items === []) {
            foreach ($financialProducts as $financial) {
                if (! is_array($financial)) {
                    continue;
                }

                $sku = (string) ($financial['product_id'] ?? '');
                $quantity = max(1, (int) ($financial['quantity'] ?? 1));
                $price = $this->number($financial['price'] ?? null) ?? $this->money($financial['customer_price'] ?? null);
                $commission = $this->number(data_get($financial, 'commission.amount'));

                $items[] = [
                    'product_name' => $sku !== '' ? $sku : '—',
                    'sku' => $sku !== '' ? $sku : null,
                    'offer_id' => null,
                    'quantity' => $quantity,
                    'price' => $price ?? 0.0,
                    'customer_price' => $this->money($financial['customer_price'] ?? null),
                    'commission' => $commission !== null ? abs($commission) : null,
                    'payout' => $this->number($financial['payout'] ?? null),
                ];
            }
        }

        return $items;
    }

    private function normalizeStatus(string $status): string
    {
        return match (strtolower($status)) {
            'delivered' => 'delivered',
            'delivering', 'driver_in_city', 'driver_in_transit', 'driver_waiting' => 'shipped',
            'cancelled', 'canceled', 'cancellation', 'not_accepted', 'rejected' => 'cancelled',
            'returned' => 'returned',
            default => 'processing',
        };
    }

    private function money(mixed $value): ?float
    {
        if (is_array($value)) {
            $value = $value['amount'] ?? $value['price'] ?? $value['value'] ?? null;
        }

        return $this->number($value);
    }

    private function number(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (float) $value : null;
    }
}
