<?php

namespace App\Services\Ozon;

use App\Models\Product;
use App\Models\ProductStockSnapshot;
use App\Models\Seller;
use App\Services\Sync\SyncRecorder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Loads current Ozon stock totals, per-warehouse stock and FBO analytics.
 */
class OzonStockSyncService
{
    private const BATCH_SIZE = 1000;

    /**
     * @var array<string, array{product: Product, data: array<string, mixed>}>
     */
    private array $snapshots = [];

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
        $products = Product::query()
            ->where('seller_id', $store->id)
            ->where('marketplace', 'ozon')
            ->get();
        $byExternal = $products->keyBy(fn (Product $product): string => (string) $product->external_product_id);
        $byOffer = $products
            ->filter(fn (Product $product): bool => filled($product->offer_id))
            ->keyBy(fn (Product $product): string => (string) $product->offer_id);
        $bySku = $products
            ->filter(fn (Product $product): bool => filled($product->sku))
            ->keyBy(fn (Product $product): string => (string) $product->sku);

        $now = Carbon::now();
        $snapshotDate = $now->copy()->startOfDay();
        $this->snapshots = [];
        $productUpdates = [];

        $cursor = null;
        $pages = 0;

        do {
            $result = $client->productStocks([], self::BATCH_SIZE, $cursor);
            $cursor = $result['cursor'];

            foreach ($result['items'] as $item) {
                $product = $this->matchProduct($item, $byExternal, $byOffer, $bySku);

                if ($product === null) {
                    continue;
                }

                $summary = $this->aggregateStockItem($item);
                $productUpdates[$product->getKey()] = [
                    'product' => $product,
                    'stock_available' => $summary['available'],
                    'stock_fbo' => $summary['fbo'],
                    'stock_fbs' => $summary['fbs'],
                ];
            }

            $recorder?->progress($cursor !== '' ? $cursor : null, count($productUpdates));
            $pages++;
        } while ($cursor !== '' && $pages < 1000);

        $offerIds = $products
            ->pluck('offer_id')
            ->filter()
            ->map(fn ($value): string => (string) $value)
            ->unique()
            ->values()
            ->all();
        $skusWithoutOffer = $products
            ->filter(fn (Product $product): bool => blank($product->offer_id) && filled($product->sku))
            ->pluck('sku')
            ->map(fn ($value): string => (string) $value)
            ->unique()
            ->values()
            ->all();

        foreach (['fbs', 'fbo'] as $scheme) {
            try {
                $this->syncWarehouseScheme(
                    $client,
                    $store,
                    $scheme,
                    'offer_id',
                    $offerIds,
                    $byExternal,
                    $byOffer,
                    $bySku,
                    $snapshotDate,
                    $recorder,
                );
            } catch (OzonApiException) {
                // The client already recorded the method error; keep the remaining blocks.
            }

            try {
                $this->syncWarehouseScheme(
                    $client,
                    $store,
                    $scheme,
                    'sku',
                    $skusWithoutOffer,
                    $byExternal,
                    $byOffer,
                    $bySku,
                    $snapshotDate,
                    $recorder,
                );
            } catch (OzonApiException) {
                // The client already recorded the method error; keep the remaining blocks.
            }
        }

        $analyticsByKey = [];
        $inTransitByProduct = [];
        $analyticsFetched = false;

        try {
            foreach ($client->analyticsStocks() as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $sku = (string) ($item['sku'] ?? '');
                $warehouseId = (string) ($item['warehouse_id'] ?? '');

                if ($sku === '' || $warehouseId === '') {
                    continue;
                }

                $analyticsByKey[$sku.'|'.$warehouseId] = $item;
                $product = $bySku->get($sku);

                if ($product !== null) {
                    $inTransitByProduct[$product->getKey()] = ($inTransitByProduct[$product->getKey()] ?? 0)
                        + max(0, (int) ($item['transit_stock_count'] ?? 0));
                }
            }
            $analyticsFetched = true;
        } catch (OzonApiException) {
            // FBO analytics is optional enrichment; the base stock sync still succeeds.
        }

        foreach ($this->snapshots as &$snapshot) {
            if ($snapshot['data']['scheme'] !== 'fbo') {
                continue;
            }

            $key = ($snapshot['data']['sku'] ?? '').'|'.$snapshot['data']['warehouse_id'];
            $analytics = $analyticsByKey[$key] ?? null;

            if ($analytics === null) {
                continue;
            }

            $snapshot['data']['in_transit'] = max(0, (int) ($analytics['transit_stock_count'] ?? 0));
            $snapshot['data']['idc'] = $this->number($analytics['idc'] ?? null);
            $snapshot['data']['ads'] = $this->number($analytics['ads'] ?? null);
            $snapshot['data']['cluster_id'] = isset($analytics['cluster_id'])
                ? (string) $analytics['cluster_id']
                : null;
            $snapshot['data']['cluster_name'] = is_string($analytics['cluster_name'] ?? null)
                ? $analytics['cluster_name']
                : null;
            $snapshot['data']['turnover_grade'] = is_string($analytics['turnover_grade'] ?? null)
                ? $analytics['turnover_grade']
                : null;
        }
        unset($snapshot);

        foreach ($analyticsByKey as $analytics) {
            $product = $bySku->get((string) ($analytics['sku'] ?? ''));
            $warehouseId = (string) ($analytics['warehouse_id'] ?? '');

            if ($product === null || $warehouseId === '') {
                continue;
            }

            $key = $this->snapshotKey($product->getKey(), $warehouseId, 'fbo');

            if (isset($this->snapshots[$key])) {
                continue;
            }

            $available = max(0, (int) ($analytics['available_stock_count'] ?? 0));
            $valid = max(0, (int) ($analytics['valid_stock_count'] ?? 0));

            $this->snapshots[$key] = [
                'product' => $product,
                'data' => [
                    'seller_id' => $store->id,
                    'marketplace' => 'ozon',
                    'external_product_id' => (string) $product->external_product_id,
                    'sku' => $product->sku ?: ($product->offer_id ?: $product->external_product_id),
                    'offer_id' => $product->offer_id,
                    'warehouse_id' => $warehouseId,
                    'warehouse_name' => is_string($analytics['warehouse_name'] ?? null)
                        ? $analytics['warehouse_name']
                        : null,
                    'scheme' => 'fbo',
                    'snapshot_date' => $snapshotDate,
                    'present' => $valid,
                    'reserved' => max(0, $valid - $available),
                    'available' => $available,
                    'in_transit' => max(0, (int) ($analytics['transit_stock_count'] ?? 0)),
                    'idc' => $this->number($analytics['idc'] ?? null),
                    'ads' => $this->number($analytics['ads'] ?? null),
                    'cluster_id' => isset($analytics['cluster_id']) ? (string) $analytics['cluster_id'] : null,
                    'cluster_name' => is_string($analytics['cluster_name'] ?? null)
                        ? $analytics['cluster_name']
                        : null,
                    'turnover_grade' => is_string($analytics['turnover_grade'] ?? null)
                        ? $analytics['turnover_grade']
                        : null,
                ],
            ];
        }

        foreach ($inTransitByProduct as $productId => $inTransit) {
            if (isset($productUpdates[$productId])) {
                continue;
            }

            $product = $products->firstWhere('id', (int) $productId);

            if ($product === null) {
                continue;
            }

            $productUpdates[$productId] = [
                'product' => $product,
                'stock_available' => (int) $product->stock_available,
                'stock_fbo' => (int) $product->stock_fbo,
                'stock_fbs' => (int) $product->stock_fbs,
            ];
        }

        DB::transaction(function () use ($store, $productUpdates, $inTransitByProduct, $analyticsFetched, $snapshotDate, $now): void {
            ProductStockSnapshot::query()
                ->where('seller_id', $store->id)
                ->where('marketplace', 'ozon')
                ->where('is_current', true)
                ->update(['is_current' => false]);

            foreach ($productUpdates as $productId => $update) {
                /** @var Product $product */
                $product = $update['product'];
                $attributes = [
                    'stock_available' => $update['stock_available'],
                    'stock_fbo' => $update['stock_fbo'],
                    'stock_fbs' => $update['stock_fbs'],
                    'status' => $update['stock_available'] > 0 ? 'active' : 'out_of_stock',
                    'stock_synced_at' => $now,
                ];

                if ($analyticsFetched) {
                    $attributes['in_transit'] = (int) ($inTransitByProduct[$productId] ?? 0);
                }

                $product->forceFill($attributes)->save();
            }

            foreach ($this->snapshots as $snapshot) {
                ProductStockSnapshot::query()->updateOrCreate(
                    [
                        'product_id' => $snapshot['product']->getKey(),
                        'warehouse_id' => $snapshot['data']['warehouse_id'],
                        'scheme' => $snapshot['data']['scheme'],
                        'snapshot_date' => $snapshotDate,
                    ],
                    $snapshot['data'] + ['is_current' => true],
                );
            }
        });

        return [
            'records' => count($this->snapshots),
            'synced_at' => $now->toDateTimeString(),
        ];
    }

    /**
     * @param  Collection<string, Product>  $byExternal
     * @param  Collection<string, Product>  $byOffer
     * @param  Collection<string, Product>  $bySku
     * @param  list<string>  $values
     */
    private function syncWarehouseScheme(
        OzonClient $client,
        Seller $store,
        string $scheme,
        string $filterType,
        array $values,
        Collection $byExternal,
        Collection $byOffer,
        Collection $bySku,
        Carbon $snapshotDate,
        ?SyncRecorder $recorder,
    ): void {
        foreach (array_chunk($values, self::BATCH_SIZE) as $chunk) {
            $cursor = null;
            $pages = 0;

            do {
                $result = $filterType === 'offer_id'
                    ? $client->productStocksByWarehouse($scheme, $chunk, [], self::BATCH_SIZE, $cursor)
                    : $client->productStocksByWarehouse($scheme, [], $chunk, self::BATCH_SIZE, $cursor);
                $cursor = $result['cursor'];

                foreach ($result['products'] as $row) {
                    $product = $this->matchProduct($row, $byExternal, $byOffer, $bySku);

                    if ($product === null) {
                        continue;
                    }

                    $warehouseId = (string) ($row['warehouse_id'] ?? '');

                    if ($warehouseId === '') {
                        continue;
                    }

                    $present = max(0, (int) ($row['present'] ?? 0));
                    $reserved = max(0, (int) ($row['reserved'] ?? 0));
                    $available = array_key_exists('free_stock', $row)
                        ? max(0, (int) $row['free_stock'])
                        : max(0, $present - $reserved);

                    $this->snapshots[$this->snapshotKey($product->getKey(), $warehouseId, $scheme)] = [
                        'product' => $product,
                        'data' => [
                            'seller_id' => $store->id,
                            'marketplace' => 'ozon',
                            'external_product_id' => (string) $product->external_product_id,
                            'sku' => $product->sku ?: ($product->offer_id ?: $product->external_product_id),
                            'offer_id' => $product->offer_id,
                            'warehouse_id' => $warehouseId,
                            'warehouse_name' => is_string($row['warehouse_name'] ?? null)
                                ? $row['warehouse_name']
                                : null,
                            'scheme' => $scheme,
                            'snapshot_date' => $snapshotDate,
                            'present' => $present,
                            'reserved' => $reserved,
                            'available' => $available,
                            'in_transit' => 0,
                            'idc' => null,
                            'ads' => null,
                            'cluster_id' => null,
                            'cluster_name' => null,
                            'turnover_grade' => null,
                        ],
                    ];
                }

                $recorder?->progress($cursor !== '' ? $cursor : null, count($this->snapshots));
                $pages++;
            } while ($cursor !== '' && $pages < 1000);
        }
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{available: int, fbo: int, fbs: int}
     */
    private function aggregateStockItem(array $item): array
    {
        $available = 0;
        $fbo = 0;
        $fbs = 0;

        foreach (is_array($item['stocks'] ?? null) ? $item['stocks'] : [] as $stock) {
            if (! is_array($stock)) {
                continue;
            }

            $present = max(0, (int) ($stock['present'] ?? 0));
            $reserved = max(0, (int) ($stock['reserved'] ?? 0));
            $value = max(0, $present - $reserved);
            $scheme = strtolower((string) ($stock['type'] ?? $stock['source'] ?? ''));
            $available += $value;

            if ($scheme === 'fbo') {
                $fbo += $value;
            } elseif (in_array($scheme, ['fbs', 'rfbs', 'fbp'], true)) {
                $fbs += $value;
            }
        }

        return ['available' => $available, 'fbo' => $fbo, 'fbs' => $fbs];
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  Collection<string, Product>  $byExternal
     * @param  Collection<string, Product>  $byOffer
     * @param  Collection<string, Product>  $bySku
     */
    private function matchProduct(
        array $item,
        Collection $byExternal,
        Collection $byOffer,
        Collection $bySku,
    ): ?Product {
        foreach ([
            ['product_id', $byExternal],
            ['offer_id', $byOffer],
            ['sku', $bySku],
        ] as [$field, $map]) {
            $value = (string) ($item[$field] ?? '');

            if ($value !== '' && $map->has($value)) {
                return $map->get($value);
            }
        }

        return null;
    }

    private function snapshotKey(int $productId, string $warehouseId, string $scheme): string
    {
        return $productId.'|'.$warehouseId.'|'.$scheme;
    }

    private function number(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (float) $value : null;
    }
}
