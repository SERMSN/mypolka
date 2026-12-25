<?php

namespace App\Services\Ozon;

use App\Models\Product;
use App\Models\Seller;
use App\Services\Sync\SyncRecorder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Loads the current Ozon product catalog into the local products table.
 *
 * The first version refreshes the whole snapshot synchronously. The service
 * is deliberately isolated from transport and scheduling so a queued sync
 * can reuse it later.
 */
class OzonCatalogSyncService
{
    private const BATCH_SIZE = 1000;

    /**
     * @return array{products: int, synced_at: string}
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
        $listItems = $this->listProducts($client, $recorder);
        $productIds = array_values(array_map(
            static fn (array $item): string => (string) ($item['product_id'] ?? ''),
            array_filter($listItems, static fn (array $item): bool => filled($item['product_id'] ?? null)),
        ));

        if ($productIds === []) {
            $this->replaceProducts($store, []);

            return $this->finish($store);
        }

        $infoById = $this->fetchInfo($client, $productIds);

        if ($infoById === []) {
            throw new OzonApiException(0, __('mypolka.stores.syncCatalog.failed'));
        }

        $categories = $this->fetchCategories($client);
        $attributesById = $this->fetchAttributes($client, $productIds);
        $skus = [];

        foreach ($listItems as $item) {
            $sku = (string) ($item['sku'] ?? data_get($infoById, ((string) ($item['product_id'] ?? '')).'.sku', ''));
            if ($sku !== '') {
                $skus[] = $sku;
            }
        }

        foreach ($infoById as $info) {
            $sku = (string) ($info['sku'] ?? '');
            if ($sku !== '') {
                $skus[] = $sku;
            }
        }

        $ratingsBySku = $this->fetchRatings($client, array_values(array_unique($skus)));
        $now = Carbon::now();
        $records = [];

        foreach ($listItems as $item) {
            $productId = (string) ($item['product_id'] ?? '');
            $info = $infoById[$productId] ?? null;

            if ($productId === '' || ! is_array($info)) {
                continue;
            }

            $offerId = filled($info['offer_id'] ?? null)
                ? (string) $info['offer_id']
                : (filled($item['offer_id'] ?? null) ? (string) $item['offer_id'] : null);
            $sku = (string) ($info['sku'] ?? $item['sku'] ?? '');
            $attributes = $attributesById[$productId] ?? [];
            $description = $this->safe(
                fn (): array => $client->productDescription($offerId, $productId),
                [],
            );
            $rating = $sku !== '' ? ($ratingsBySku[$sku] ?? []) : [];

            $records[] = $this->normalizeProduct(
                $store,
                $item,
                $info,
                $attributes,
                $description,
                $rating,
                $categories,
                $now,
            );
        }

        $this->replaceProducts($store, $records);

        return $this->finish($store);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listProducts(OzonClient $client, ?SyncRecorder $recorder = null): array
    {
        $items = [];
        $lastId = null;
        $pages = 0;

        do {
            $result = $client->productList(['visibility' => 'ALL'], self::BATCH_SIZE, $lastId);
            $pageItems = is_array($result['items'] ?? null) ? $result['items'] : [];
            $previousLastId = $lastId;
            $lastId = isset($result['last_id']) ? (string) $result['last_id'] : '';

            foreach ($pageItems as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $productId = (string) ($item['product_id'] ?? '');
                if ($productId !== '') {
                    $items[$productId] = $item;
                }
            }

            $recorder?->progress($lastId, count($items));

            $pages++;
        } while ($lastId !== '' && $lastId !== $previousLastId && $pageItems !== [] && $pages < 1000);

        return array_values($items);
    }

    /**
     * @param  list<string>  $productIds
     * @return array<string, array<string, mixed>>
     */
    private function fetchInfo(OzonClient $client, array $productIds): array
    {
        $items = [];

        foreach (array_chunk($productIds, self::BATCH_SIZE) as $chunk) {
            foreach ($client->productInfoList($chunk) as $item) {
                $productId = (string) ($item['id'] ?? $item['product_id'] ?? '');
                if ($productId !== '') {
                    $items[$productId] = $item;
                }
            }
        }

        return $items;
    }

    /**
     * @return array{categories: array<string, string>, types: array<string, string>}
     */
    private function fetchCategories(OzonClient $client): array
    {
        $tree = $this->safe(fn (): array => $client->categoryTree(), []);
        $categories = [];
        $types = [];
        $this->flattenCategories($tree, $categories, $types);

        return ['categories' => $categories, 'types' => $types];
    }

    /**
     * @param  list<string>  $productIds
     * @return array<string, array<string, mixed>>
     */
    private function fetchAttributes(OzonClient $client, array $productIds): array
    {
        $items = [];

        foreach (array_chunk($productIds, self::BATCH_SIZE) as $chunk) {
            $lastId = null;
            $pages = 0;

            do {
                $result = $this->safe(
                    fn (): array => $client->productAttributes($chunk, self::BATCH_SIZE, $lastId),
                    ['items' => [], 'last_id' => ''],
                );
                $previousLastId = $lastId;
                $lastId = (string) ($result['last_id'] ?? '');

                foreach ($result['items'] ?? [] as $item) {
                    $productId = (string) ($item['id'] ?? '');
                    if ($productId !== '') {
                        $items[$productId] = $item;
                    }
                }

                $pages++;
            } while ($lastId !== '' && $lastId !== $previousLastId && $pages < 1000);
        }

        return $items;
    }

    /**
     * @param  list<string>  $skus
     * @return array<string, array<string, mixed>>
     */
    private function fetchRatings(OzonClient $client, array $skus): array
    {
        $items = [];

        foreach (array_chunk($skus, self::BATCH_SIZE) as $chunk) {
            $ratings = $this->safe(fn (): array => $client->productRatings($chunk), []);

            foreach ($ratings as $rating) {
                $sku = (string) ($rating['sku'] ?? '');
                if ($sku !== '') {
                    $items[$sku] = $rating;
                }
            }
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $info
     * @param  array<string, mixed>  $attributesItem
     * @param  array<string, mixed>  $descriptionItem
     * @param  array<string, mixed>  $rating
     * @param  array{categories: array<string, string>, types: array<string, string>}  $categories
     * @return array<string, mixed>
     */
    private function normalizeProduct(
        Seller $store,
        array $item,
        array $info,
        array $attributesItem,
        array $descriptionItem,
        array $rating,
        array $categories,
        Carbon $now,
    ): array {
        $productId = (string) ($item['product_id'] ?? $info['id'] ?? '');
        $offerId = filled($info['offer_id'] ?? null)
            ? (string) $info['offer_id']
            : (filled($item['offer_id'] ?? null) ? (string) $item['offer_id'] : null);
        $sku = (string) ($info['sku'] ?? $item['sku'] ?? '');

        $images = data_get($info, 'images');
        if (! is_array($images) || $images === []) {
            $images = data_get($attributesItem, 'images', []);
        }
        $images = is_array($images) ? array_values(array_filter($images, 'is_string')) : [];

        $barcodes = data_get($info, 'barcodes');
        if (! is_array($barcodes) || $barcodes === []) {
            $barcodes = data_get($attributesItem, 'barcodes', []);
        }
        $barcodes = is_array($barcodes) ? array_values(array_filter($barcodes, 'is_string')) : [];

        $attributes = data_get($attributesItem, 'attributes', []);
        $attributes = is_array($attributes) ? $attributes : [];
        $brand = $this->brandFromAttributes($attributes);
        $description = (string) data_get($descriptionItem, 'description', '');
        $contentRating = $this->number(data_get($rating, 'rating'));
        $hasVideo = $this->ratingHasVideo($rating);
        $categoryId = (string) ($info['description_category_id'] ?? '');
        $typeId = (string) ($info['type_id'] ?? '');
        $stock = $this->stockSummary($info);

        $descriptionLength = mb_strlen($description);
        $photoCount = count($images);
        $archived = (bool) ($info['is_archived'] ?? $item['archived'] ?? false);
        $rawStatus = data_get($info, 'statuses.status');
        $rawStatus = is_string($rawStatus) ? $rawStatus : null;

        return [
            'seller_id' => $store->id,
            'marketplace' => 'ozon',
            'external_product_id' => $productId,
            'offer_id' => $offerId,
            'sku' => $sku !== '' ? $sku : null,
            'name' => (string) ($info['name'] ?? $item['name'] ?? $offerId ?? $productId),
            'category_id' => $categoryId !== '' ? $categoryId : null,
            'category_name' => $categories['categories'][$categoryId] ?? null,
            'type_id' => $typeId !== '' ? $typeId : null,
            'type_name' => $categories['types'][$typeId] ?? null,
            'brand' => $brand,
            'price' => $this->number(data_get($info, 'price')),
            'old_price' => $this->number(data_get($info, 'old_price')),
            'min_price' => $this->number(data_get($info, 'min_price')),
            'net_price' => $this->number(data_get($info, 'net_price')),
            'cost' => null,
            'currency' => $store->currency_code ?: 'RUB',
            'stock_available' => $stock['available'],
            'stock_fbo' => $stock['fbo'],
            'stock_fbs' => $stock['fbs'],
            'in_transit' => 0,
            'photo_count' => $photoCount,
            'video_count' => $hasVideo ? 1 : 0,
            'description_length' => $descriptionLength,
            'characteristics_count' => count($attributes),
            'content_rating' => $contentRating,
            'description' => $description !== '' ? $description : null,
            'images' => $images,
            'barcodes' => $barcodes,
            'attributes' => $attributes,
            'raw' => $info,
            'has_photo' => $photoCount > 0,
            'has_barcode' => $barcodes !== [],
            'has_seo_title' => false,
            'has_seo_description' => false,
            'has_video' => $hasVideo,
            'archived' => $archived,
            'is_present' => true,
            'status' => $stock['available'] > 0 ? 'active' : 'out_of_stock',
            'raw_status' => $rawStatus,
            'synced_at' => $now,
        ];
    }

    /**
     * @param  array<string, mixed>  $info
     * @return array{available: int, fbo: int, fbs: int}
     */
    private function stockSummary(array $info): array
    {
        $available = 0;
        $fbo = 0;
        $fbs = 0;

        foreach (data_get($info, 'stocks.stocks', []) as $stock) {
            if (! is_array($stock)) {
                continue;
            }

            $present = max(0, (int) ($stock['present'] ?? 0));
            $reserved = max(0, (int) ($stock['reserved'] ?? 0));
            $value = max(0, $present - $reserved);
            $source = strtoupper((string) ($stock['source'] ?? ''));
            $available += $value;

            if ($source === 'FBO') {
                $fbo += $value;
            } elseif (in_array($source, ['FBS', 'RFBS', 'FBP'], true)) {
                $fbs += $value;
            }
        }

        return ['available' => $available, 'fbo' => $fbo, 'fbs' => $fbs];
    }

    /**
     * @param  array<int, mixed>  $attributes
     */
    private function brandFromAttributes(array $attributes): ?string
    {
        foreach ($attributes as $attribute) {
            if (! is_array($attribute) || (int) ($attribute['id'] ?? 0) !== 85) {
                continue;
            }

            $value = data_get($attribute, 'values.0.value');

            return is_string($value) && trim($value) !== '' ? $value : null;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $rating
     */
    private function ratingHasVideo(array $rating): bool
    {
        foreach (($rating['groups'] ?? []) as $group) {
            if (! is_array($group) || ($group['key'] ?? null) !== 'media') {
                continue;
            }

            foreach (($group['conditions'] ?? []) as $condition) {
                if (is_array($condition)
                    && ($condition['key'] ?? null) === 'media_video'
                    && (bool) ($condition['fulfilled'] ?? false)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array<int, mixed>  $nodes
     * @param  array<string, string>  $categories
     * @param  array<string, string>  $types
     */
    private function flattenCategories(array $nodes, array &$categories, array &$types): void
    {
        foreach ($nodes as $node) {
            if (! is_array($node)) {
                continue;
            }

            $categoryId = (string) ($node['description_category_id'] ?? $node['category_id'] ?? '');
            $categoryName = $node['category_name'] ?? $node['name'] ?? null;
            if ($categoryId !== '' && is_string($categoryName)) {
                $categories[$categoryId] = $categoryName;
            }

            $typeId = (string) ($node['type_id'] ?? '');
            $typeName = $node['type_name'] ?? null;
            if ($typeId !== '' && is_string($typeName)) {
                $types[$typeId] = $typeName;
            }

            $children = $node['children'] ?? [];
            if (is_array($children)) {
                $this->flattenCategories($children, $categories, $types);
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $records
     */
    private function replaceProducts(Seller $store, array $records): void
    {
        DB::transaction(function () use ($store, $records): void {
            Product::query()
                ->where('seller_id', $store->id)
                ->where('marketplace', 'ozon')
                ->update(['is_present' => false]);

            foreach ($records as $record) {
                Product::query()->updateOrCreate(
                    [
                        'seller_id' => $store->id,
                        'marketplace' => 'ozon',
                        'external_product_id' => $record['external_product_id'],
                    ],
                    $record,
                );
            }
        });
    }

    /**
     * @return array{products: int, synced_at: string}
     */
    private function finish(Seller $store): array
    {
        $syncedAt = Carbon::now();
        $store->forceFill(['last_synced_at' => $syncedAt])->save();

        return [
            'products' => Product::query()
                ->where('seller_id', $store->id)
                ->where('marketplace', 'ozon')
                ->where('is_present', true)
                ->where('archived', false)
                ->count(),
            'synced_at' => $syncedAt->toDateTimeString(),
        ];
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @param  T  $default
     * @return T
     */
    private function safe(callable $callback, mixed $default): mixed
    {
        try {
            return $callback();
        } catch (OzonApiException) {
            return $default;
        }
    }

    private function number(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (float) $value : null;
    }
}
