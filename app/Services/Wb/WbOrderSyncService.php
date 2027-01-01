<?php

namespace App\Services\Wb;

use App\Models\Order;
use App\Models\Product;
use App\Models\Seller;
use App\Models\SyncRun;
use App\Services\Sync\SyncRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Loads the Wildberries order feed and FBS assembly tasks into orders.
 *
 * One Wildberries srid is one order row. FBS details enrich the feed record.
 */
class WbOrderSyncService
{
    private const FEED_PAGE_SIZE = 1000;

    private const FBS_PAGE_SIZE = 1000;

    private const FEED_MAX_DAYS = 30;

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
        $lookback = max(1, (int) config('wb.sync.types.orders.lookback_days', 30));
        $lastRun = $recorder?->isReconciliation()
            ? null
            : SyncRun::query()
                ->where('seller_id', $store->id)
                ->where('type', 'orders')
                ->where('status', SyncRun::STATUS_SUCCESS)
                ->latest('finished_at')
                ->first();
        $from = $lastRun?->finished_at !== null
            ? CarbonImmutable::instance($lastRun->finished_at)->subDay()
            : $now->subDays($lookback);
        $earliest = $now->subDays(self::FEED_MAX_DAYS);

        if ($from->lt($earliest)) {
            $from = $earliest;
        }

        $to = $now;

        if ($from->gt($to)) {
            $from = $to;
        }

        $feed = [];
        $fbs = [];
        $successfulCalls = 0;
        $firstException = null;

        try {
            $feed = $this->fetchFeed($client, $from, $to, $recorder);
            $successfulCalls++;
        } catch (WbApiException $exception) {
            $firstException ??= $exception;
        }

        try {
            $fbs = $this->fetchFbsOrders($client, $from, $to, $recorder);
            $successfulCalls++;
        } catch (WbApiException $exception) {
            $firstException ??= $exception;
        }

        if ($successfulCalls === 0 && $firstException !== null) {
            throw $firstException;
        }

        $fbsBySrid = [];
        $feedBySrid = [];

        foreach ($feed as $order) {
            if (! is_array($order)) {
                continue;
            }

            $srid = (string) ($order['srid'] ?? '');

            if ($srid !== '') {
                $feedBySrid[$srid] = $order;
            }
        }

        foreach ($fbs as $order) {
            if (! is_array($order)) {
                continue;
            }

            $srid = (string) ($order['rid'] ?? $order['srid'] ?? '');

            if ($srid !== '') {
                $fbsBySrid[$srid] = $order;
            }
        }

        $products = Product::query()
            ->where('seller_id', $store->id)
            ->where('marketplace', 'wildberries')
            ->get()
            ->keyBy(fn (Product $product): string => (string) ($product->sku ?: $product->external_product_id));

        $records = 0;

        foreach (array_unique(array_merge(array_keys($feedBySrid), array_keys($fbsBySrid))) as $srid) {
            $this->upsertOrder(
                $store,
                (string) $srid,
                $feedBySrid[$srid] ?? [],
                $fbsBySrid[$srid] ?? [],
                $products,
                $now,
            );
            $records++;
        }

        $recorder?->progress(null, $records);

        return [
            'records' => $records,
            'synced_at' => $now->toDateTimeString(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchFeed(
        WbClient $client,
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?SyncRecorder $recorder,
    ): array {
        $orders = [];
        $offset = 0;
        $pages = 0;

        do {
            $result = $client->orderFeed([
                'selectedPeriod' => [
                    'start' => $from->toIso8601String(),
                    'end' => $to->toIso8601String(),
                ],
                'pagination' => [
                    'limit' => self::FEED_PAGE_SIZE,
                    'offset' => $offset,
                ],
            ]);
            $page = $result['orders'];

            foreach ($page as $order) {
                if (is_array($order)) {
                    $orders[] = $order;
                }
            }

            $count = count($page);
            $offset += $count;
            $recorder?->progress($offset > 0 ? (string) $offset : null, count($orders));
            $pages++;
        } while ($count === self::FEED_PAGE_SIZE && $pages < 1000);

        return $orders;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchFbsOrders(
        WbClient $client,
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?SyncRecorder $recorder,
    ): array {
        $orders = [];
        $next = 0;
        $pages = 0;

        do {
            $result = $client->fbsOrders(
                self::FBS_PAGE_SIZE,
                $next,
                $from->getTimestamp(),
                $to->getTimestamp(),
            );
            $page = $result['orders'];
            $next = (int) $result['next'];

            foreach ($page as $order) {
                if (is_array($order)) {
                    $orders[] = $order;
                }
            }

            $recorder?->progress($next > 0 ? (string) $next : null, count($orders));
            $pages++;
        } while ($next > 0 && $pages < 1000 && $page !== []);

        return $orders;
    }

    /**
     * @param  array<string, mixed>  $feed
     * @param  array<string, mixed>  $fbs
     * @param  \Illuminate\Support\Collection<string, Product>  $products
     */
    private function upsertOrder(
        Seller $store,
        string $srid,
        array $feed,
        array $fbs,
        $products,
        CarbonImmutable $now,
    ): void {
        $orderedAt = $this->date($feed['createdAt'] ?? $fbs['createdAt'] ?? null);

        if ($orderedAt === null) {
            return;
        }

        $status = $this->status($feed['status'] ?? null);

        if ($status === null) {
            $status = $this->fbsStatus($fbs);
        }

        $sku = (string) ($feed['nmId'] ?? $fbs['nmId'] ?? '');
        $product = $sku !== '' ? $products->get($sku) : null;
        $offerId = $fbs['article'] ?? $product?->offer_id ?? null;
        $price = $this->number($feed['sellerPrice'] ?? null) ?? $this->fbsPrice($fbs);
        $total = round($price ?? 0.0, 2);
        $scheme = $this->scheme($feed, $fbs);
        $rawStatus = $feed['status'] ?? $fbs['supplierStatus'] ?? $fbs['wbStatus'] ?? null;
        $analytics = $feed === [] ? null : array_filter([
            'destinationCity' => $feed['destinationCity'] ?? null,
            'destinationDistrict' => $feed['destinationDistrict'] ?? null,
            'warehouseRegion' => $feed['warehouseRegion'] ?? null,
            'isMp' => $feed['isMp'] ?? null,
            'isB2b' => $feed['isB2b'] ?? null,
        ], static fn ($value): bool => $value !== null && $value !== '');

        $existing = Order::query()
            ->where('seller_id', $store->id)
            ->where('marketplace', 'wildberries')
            ->where('order_number', $srid)
            ->first();

        if ($existing !== null && $existing->status === 'returned' && $status !== 'returned') {
            $status = 'returned';
        }

        DB::transaction(function () use (
            $store,
            $srid,
            $feed,
            $fbs,
            $orderedAt,
            $status,
            $sku,
            $product,
            $offerId,
            $price,
            $total,
            $scheme,
            $rawStatus,
            $analytics,
            $now,
        ): void {
            $order = Order::query()->updateOrCreate(
                [
                    'seller_id' => $store->id,
                    'marketplace' => 'wildberries',
                    'order_number' => $srid,
                ],
                [
                    'external_order_number' => isset($fbs['id']) ? (string) $fbs['id'] : null,
                    'external_order_id' => isset($fbs['orderUid'])
                        ? (string) $fbs['orderUid']
                        : (isset($fbs['id']) ? (string) $fbs['id'] : null),
                    'customer_name' => null,
                    'status' => $status,
                    'scheme' => $scheme,
                    'raw_status' => is_scalar($rawStatus) ? (string) $rawStatus : null,
                    'substatus' => isset($fbs['supplierStatus']) ? (string) $fbs['supplierStatus'] : null,
                    'delivery_method' => isset($fbs['deliveryType']) ? (string) $fbs['deliveryType'] : null,
                    'warehouse' => isset($feed['warehouseName']) ? (string) $feed['warehouseName'] : null,
                    'warehouse_id' => isset($fbs['warehouseId']) ? (string) $fbs['warehouseId'] : null,
                    'total' => $total,
                    'items_count' => 1,
                    'ordered_at' => $orderedAt,
                    'financial_data' => null,
                    'analytics_data' => $analytics === [] ? null : $analytics,
                    'raw_payload' => [
                        'orderFeed' => $feed === [] ? null : $feed,
                        'fbs' => $fbs === [] ? null : $fbs,
                    ],
                    'synced_at' => $now,
                ],
            );

            $order->items()->delete();
            $order->items()->create([
                'product_name' => $this->productName($sku, $product, $offerId),
                'sku' => $sku !== '' ? $sku : null,
                'offer_id' => is_scalar($offerId) && (string) $offerId !== '' ? (string) $offerId : null,
                'quantity' => 1,
                'price' => $price ?? 0.0,
                'customer_price' => $price,
                'commission' => null,
                'payout' => null,
            ]);
        });
    }

    private function productName(string $sku, ?Product $product, mixed $offerId): string
    {
        if ($product !== null && filled($product->name)) {
            return (string) $product->name;
        }

        if (is_scalar($offerId) && trim((string) $offerId) !== '') {
            return (string) $offerId;
        }

        return $sku !== '' ? $sku : '—';
    }

    /**
     * @param  array<string, mixed>  $feed
     * @param  array<string, mixed>  $fbs
     */
    private function scheme(array $feed, array $fbs): ?string
    {
        if ($fbs !== []) {
            return 'fbs';
        }

        if (array_key_exists('isMp', $feed)) {
            return (bool) $feed['isMp'] ? 'fbs' : 'fbo';
        }

        return null;
    }

    private function status(mixed $status): ?string
    {
        if (! is_string($status) || trim($status) === '') {
            return null;
        }

        return match (strtolower(trim($status))) {
            'created', 'new' => 'processing',
            'buyout', 'sold' => 'delivered',
            'cancel', 'cancelled', 'canceled' => 'cancelled',
            'return', 'returndefective', 'returned' => 'returned',
            default => 'processing',
        };
    }

    /**
     * @param  array<string, mixed>  $fbs
     */
    private function fbsStatus(array $fbs): string
    {
        $supplier = strtolower((string) ($fbs['supplierStatus'] ?? ''));
        $wb = strtolower((string) ($fbs['wbStatus'] ?? ''));

        return match ($supplier) {
            'cancel' => 'cancelled',
            'complete' => match ($wb) {
                'defect' => 'returned',
                'sold' => 'delivered',
                default => 'processing',
            },
            default => 'processing',
        };
    }

    /**
     * @param  array<string, mixed>  $fbs
     */
    private function fbsPrice(array $fbs): ?float
    {
        $price = $this->number($fbs['salePrice'] ?? $fbs['finalPrice'] ?? $fbs['price'] ?? null);

        return $price !== null ? round($price / 100, 2) : null;
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if (is_numeric($value)) {
            return CarbonImmutable::createFromTimestamp((int) $value);
        }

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
