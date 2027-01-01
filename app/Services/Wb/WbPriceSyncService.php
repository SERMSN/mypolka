<?php

namespace App\Services\Wb;

use App\Models\Product;
use App\Models\ProductPriceSnapshot;
use App\Models\Seller;
use App\Services\Sync\SyncRecorder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Loads current Wildberries prices and stores one snapshot per product per day.
 */
class WbPriceSyncService
{
    private const BATCH_SIZE = 1000;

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
        $byOffer = $products
            ->filter(fn (Product $product): bool => filled($product->offer_id))
            ->keyBy(fn (Product $product): string => (string) $product->offer_id);

        $now = Carbon::now();
        $snapshotDate = $now->copy()->startOfDay();
        $records = 0;
        $offset = 0;
        $pages = 0;

        do {
            $goods = $client->goodsPrices(self::BATCH_SIZE, $offset);
            $page = [];

            foreach ($goods as $good) {
                if (! is_array($good)) {
                    continue;
                }

                $product = $this->matchProduct($good, $byExternal, $byOffer);

                if ($product === null) {
                    continue;
                }

                $prices = $this->prices($good, $store);

                if ($prices === null) {
                    continue;
                }

                $page[] = [
                    'product' => $product,
                    'prices' => $prices,
                ];
            }

            if ($page !== []) {
                DB::transaction(function () use ($page, $now, $snapshotDate): void {
                    foreach ($page as $row) {
                        /** @var Product $product */
                        $product = $row['product'];
                        $prices = $row['prices'];

                        $product->forceFill([
                            'price' => $prices['price'],
                            'old_price' => $prices['old_price'],
                            'net_price' => $prices['net_price'],
                            'currency' => $prices['currency'],
                            'price_synced_at' => $now,
                        ])->save();

                        ProductPriceSnapshot::query()->updateOrCreate(
                            [
                                'product_id' => $product->getKey(),
                                'snapshot_date' => $snapshotDate,
                            ],
                            [
                                'seller_id' => $product->seller_id,
                                'marketplace' => 'wildberries',
                                'external_product_id' => (string) $product->external_product_id,
                                'sku' => (string) ($product->sku ?: $product->external_product_id),
                                'offer_id' => $product->offer_id,
                                'snapshot_date' => $snapshotDate,
                                'price' => $prices['price'],
                                'old_price' => $prices['old_price'],
                                'min_price' => null,
                                'net_price' => $prices['net_price'],
                                'currency' => $prices['currency'],
                            ],
                        );
                    }
                });

                $records += count($page);
            }

            $count = count($goods);
            $offset += $count;
            $recorder?->progress((string) $offset, $records);
            $pages++;
        } while ($count === self::BATCH_SIZE && $pages < 1000);

        return [
            'records' => $records,
            'synced_at' => $now->toDateTimeString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $good
     * @return array{price: float, old_price: float|null, net_price: float|null, currency: string}|null
     */
    private function prices(array $good, Seller $store): ?array
    {
        $sizes = is_array($good['sizes'] ?? null) ? $good['sizes'] : [];
        $size = is_array($sizes[0] ?? null) ? $sizes[0] : [];
        $price = $this->number($size['discountedPrice'] ?? null)
            ?? $this->number($size['price'] ?? null);

        if ($price === null) {
            return null;
        }

        $currency = $good['currencyIsoCode4217'] ?? null;
        $currency = is_string($currency) && $currency !== '' ? $currency : null;

        return [
            'price' => $price,
            'old_price' => $this->number($size['price'] ?? null),
            'net_price' => $this->number($size['clubDiscountedPrice'] ?? null)
                ?? $this->number($size['discountedPrice'] ?? null),
            'currency' => $currency ?? ($store->currency_code ?: 'RUB'),
        ];
    }

    /**
     * @param  array<string, mixed>  $good
     * @param  Collection<string, Product>  $byExternal
     * @param  Collection<string, Product>  $byOffer
     */
    private function matchProduct(array $good, Collection $byExternal, Collection $byOffer): ?Product
    {
        $nmId = (string) ($good['nmID'] ?? $good['nmId'] ?? '');

        if ($nmId !== '' && $byExternal->has($nmId)) {
            return $byExternal->get($nmId);
        }

        $offerId = (string) ($good['vendorCode'] ?? '');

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
