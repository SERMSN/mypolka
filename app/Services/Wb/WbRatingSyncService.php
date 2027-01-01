<?php

namespace App\Services\Wb;

use App\Models\Product;
use App\Models\Seller;
use App\Services\Sync\SyncRecorder;
use Carbon\CarbonImmutable;

/**
 * Loads Wildberries item ratings and merges them into the product catalog.
 */
class WbRatingSyncService
{
    private const PAGE_SIZE = 1000;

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
        $lookback = max(1, (int) config('wb.sync.types.ratings.lookback_days', 30));
        $start = $now->subDays($lookback - 1)->startOfDay();
        $end = $now->startOfDay();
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

        $records = 0;
        $offset = 0;
        $pages = 0;

        do {
            $result = $client->itemRating([
                'currentPeriod' => [
                    'start' => $start->toDateString(),
                    'end' => $end->toDateString(),
                ],
                'orderBy' => [
                    'field' => 'feedbackCount',
                    'mode' => 'desc',
                ],
                'offset' => $offset,
                'limit' => self::PAGE_SIZE,
            ]);
            $items = $result['items'];

            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $nmId = (string) ($item['nmId'] ?? $item['nmID'] ?? '');

                if ($nmId === '') {
                    continue;
                }

                $product = $byExternal->get($nmId) ?? $bySku->get($nmId);

                if ($product === null) {
                    continue;
                }

                $rating = $this->number($item['rating'] ?? null);

                if ($rating === null) {
                    continue;
                }

                $raw = is_array($product->raw) ? $product->raw : [];
                $raw['rating'] = $item;

                $product->forceFill([
                    'content_rating' => min(100, max(0, (int) round($rating * 10))),
                    'raw' => $raw,
                ])->save();

                $records++;
            }

            $count = count($items);
            $offset += $count;
            $recorder?->progress((string) $offset, $records);
            $pages++;
        } while ($count === self::PAGE_SIZE && $pages < 1000);

        return [
            'records' => $records,
            'synced_at' => $now->toDateTimeString(),
        ];
    }

    private function number(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (float) $value : null;
    }
}
