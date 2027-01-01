<?php

namespace App\Services\Wb;

use App\Models\Product;
use App\Models\ProductStockSnapshot;
use App\Models\Seller;
use App\Services\Sync\SyncRecorder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Loads Wildberries FBO and FBS stock per warehouse.
 */
class WbStockSyncService
{
    /**
     * @var array<string, array{product: Product, data: array<string, mixed>}>
     */
    private array $snapshots = [];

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
        $products = Product::query()
            ->where('seller_id', $store->id)
            ->where('marketplace', 'wildberries')
            ->get();
        $byExternal = $products->keyBy(
            fn (Product $product): string => (string) $product->external_product_id,
        );
        $bySku = $products
            ->filter(fn (Product $product): bool => filled($product->sku))
            ->keyBy(fn (Product $product): string => (string) $product->sku);

        $now = Carbon::now();
        $snapshotDate = $now->copy()->startOfDay();
        $this->snapshots = [];
        $totals = [];

        $reports = [
            'fbo' => $client->wbWarehouseStocks(),
            'fbs' => $client->sellerWarehouseStocks(),
        ];

        foreach ($reports as $scheme => $items) {
            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $product = $this->matchProduct($item, $byExternal, $bySku);

                if ($product === null) {
                    continue;
                }

                $warehouseId = (string) ($item['warehouseId'] ?? '');

                if ($warehouseId === '') {
                    continue;
                }

                $quantity = max(0, (int) ($item['quantity'] ?? 0));
                $inTransit = $scheme === 'fbo'
                    ? max(0, (int) ($item['inWayToClient'] ?? 0))
                        + max(0, (int) ($item['inWayFromClient'] ?? 0))
                    : 0;
                $key = $this->snapshotKey($product->getKey(), $warehouseId, $scheme);

                if (isset($this->snapshots[$key])) {
                    $this->snapshots[$key]['data']['present'] += $quantity;
                    $this->snapshots[$key]['data']['available'] += $quantity;
                    $this->snapshots[$key]['data']['in_transit'] += $inTransit;

                    continue;
                }

                $this->snapshots[$key] = [
                    'product' => $product,
                    'data' => [
                        'seller_id' => $store->id,
                        'marketplace' => 'wildberries',
                        'external_product_id' => (string) $product->external_product_id,
                        'sku' => (string) ($product->sku ?: $product->external_product_id),
                        'offer_id' => $product->offer_id,
                        'warehouse_id' => $warehouseId,
                        'warehouse_name' => is_string($item['warehouseName'] ?? null)
                            ? $item['warehouseName']
                            : null,
                        'scheme' => $scheme,
                        'snapshot_date' => $snapshotDate,
                        'present' => $quantity,
                        'reserved' => 0,
                        'available' => $quantity,
                        'in_transit' => $inTransit,
                        'idc' => null,
                        'ads' => null,
                        'cluster_id' => null,
                        'cluster_name' => null,
                        'turnover_grade' => null,
                    ],
                ];
            }
        }

        foreach ($this->snapshots as $snapshot) {
            $productId = $snapshot['product']->getKey();
            $scheme = $snapshot['data']['scheme'];
            $totals[$productId][$scheme] = ($totals[$productId][$scheme] ?? 0)
                + (int) $snapshot['data']['available'];
            $totals[$productId]['in_transit'] = ($totals[$productId]['in_transit'] ?? 0)
                + (int) $snapshot['data']['in_transit'];
        }

        DB::transaction(function () use ($store, $products, $totals, $snapshotDate, $now): void {
            ProductStockSnapshot::query()
                ->where('seller_id', $store->id)
                ->where('marketplace', 'wildberries')
                ->where('is_current', true)
                ->update(['is_current' => false]);

            foreach ($products as $product) {
                $fbo = (int) ($totals[$product->getKey()]['fbo'] ?? 0);
                $fbs = (int) ($totals[$product->getKey()]['fbs'] ?? 0);
                $available = $fbo + $fbs;

                $product->forceFill([
                    'stock_available' => $available,
                    'stock_fbo' => $fbo,
                    'stock_fbs' => $fbs,
                    'in_transit' => (int) ($totals[$product->getKey()]['in_transit'] ?? 0),
                    'status' => $available > 0 ? 'active' : 'out_of_stock',
                    'stock_synced_at' => $now,
                ])->save();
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
     * @param  array<string, mixed>  $item
     * @param  Collection<string, Product>  $byExternal
     * @param  Collection<string, Product>  $bySku
     */
    private function matchProduct(array $item, Collection $byExternal, Collection $bySku): ?Product
    {
        $nmId = (string) ($item['nmId'] ?? $item['nmID'] ?? '');

        if ($nmId !== '' && $byExternal->has($nmId)) {
            return $byExternal->get($nmId);
        }

        if ($nmId !== '' && $bySku->has($nmId)) {
            return $bySku->get($nmId);
        }

        return null;
    }

    private function snapshotKey(int $productId, string $warehouseId, string $scheme): string
    {
        return $productId.'|'.$warehouseId.'|'.$scheme;
    }
}
