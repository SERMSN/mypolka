<?php

namespace App\Services\Ozon;

use App\Models\Product;
use App\Models\ProductPriceSnapshot;
use App\Models\Seller;
use App\Services\Sync\SyncRecorder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Loads current Ozon prices and stores one price snapshot per product per day.
 */
class OzonPriceSyncService
{
    private const BATCH_SIZE = 1000;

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

        $now = Carbon::now();
        $snapshotDate = $now->copy()->startOfDay();
        $records = 0;
        $cursor = null;
        $pages = 0;

        do {
            $result = $client->productPrices([], self::BATCH_SIZE, $cursor);
            $cursor = $result['cursor'];
            $page = [];

            foreach ($result['items'] as $item) {
                $product = $this->matchProduct($item, $byExternal, $byOffer);

                if ($product === null) {
                    continue;
                }

                $priceData = is_array($item['price'] ?? null) ? $item['price'] : [];
                $price = $this->number($priceData['price'] ?? null);

                if ($price === null) {
                    continue;
                }

                $page[] = [
                    'product' => $product,
                    'snapshot' => [
                        'seller_id' => $store->id,
                        'marketplace' => 'ozon',
                        'external_product_id' => (string) $product->external_product_id,
                        'sku' => $product->sku ?: ($product->offer_id ?: $product->external_product_id),
                        'offer_id' => $product->offer_id,
                        'snapshot_date' => $snapshotDate,
                        'price' => $price,
                        'old_price' => $this->number($priceData['old_price'] ?? null),
                        'min_price' => $this->number($priceData['min_price'] ?? null),
                        'net_price' => $this->number($priceData['net_price'] ?? null),
                        'currency' => is_string($priceData['currency_code'] ?? null)
                            ? $priceData['currency_code']
                            : ($store->currency_code ?: 'RUB'),
                    ],
                    'price_indexes' => is_array($item['price_indexes'] ?? null) ? $item['price_indexes'] : null,
                    'commissions' => is_array($item['commissions'] ?? null) ? $item['commissions'] : null,
                    'acquiring' => $this->number($item['acquiring'] ?? null),
                ];
            }

            if ($page !== []) {
                DB::transaction(function () use ($page, $now, $snapshotDate): void {
                    foreach ($page as $row) {
                        /** @var Product $product */
                        $product = $row['product'];
                        $snapshot = $row['snapshot'];

                        $product->forceFill([
                            'price' => $snapshot['price'],
                            'old_price' => $snapshot['old_price'],
                            'min_price' => $snapshot['min_price'],
                            'net_price' => $snapshot['net_price'],
                            'currency' => $snapshot['currency'],
                            'price_indexes' => $row['price_indexes'],
                            'commissions' => $row['commissions'],
                            'acquiring' => $row['acquiring'],
                            'price_synced_at' => $now,
                        ])->save();

                        ProductPriceSnapshot::query()->updateOrCreate(
                            [
                                'product_id' => $product->getKey(),
                                'snapshot_date' => $snapshotDate,
                            ],
                            $snapshot,
                        );
                    }
                });

                $records += count($page);
            }

            $recorder?->progress($cursor !== '' ? $cursor : null, $records);
            $pages++;
        } while ($cursor !== '' && $pages < 1000);

        return [
            'records' => $records,
            'synced_at' => $now->toDateTimeString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  Collection<string, Product>  $byExternal
     * @param  Collection<string, Product>  $byOffer
     */
    private function matchProduct(array $item, Collection $byExternal, Collection $byOffer): ?Product
    {
        $productId = (string) ($item['product_id'] ?? '');

        if ($productId !== '' && $byExternal->has($productId)) {
            return $byExternal->get($productId);
        }

        $offerId = (string) ($item['offer_id'] ?? '');

        if ($offerId !== '' && $byOffer->has($offerId)) {
            return $byOffer->get($offerId);
        }

        return null;
    }

    private function number(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (float) $value : null;
    }
}
