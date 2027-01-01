<?php

namespace App\Services\Wb;

use App\Models\Product;
use App\Models\Seller;
use App\Services\Sync\SyncRecorder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Loads the Wildberries card catalog and current prices into products.
 */
class WbCatalogSyncService
{
    private const CARD_PAGE_SIZE = 100;

    private const PRICE_PAGE_SIZE = 1000;

    /**
     * @return array{products: int, synced_at: string}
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
        $cards = $this->fetchCards($client, $recorder);

        if ($cards === []) {
            $this->replaceProducts($store, []);

            return $this->finish($store);
        }

        try {
            $prices = $this->fetchPrices($client, $recorder);
        } catch (WbApiException) {
            // The client already recorded the method error; keep the catalog.
            $prices = [];
        }

        $now = Carbon::now();
        $records = [];

        foreach ($cards as $card) {
            $records[] = $this->normalizeProduct($store, $card, $prices, $now);
        }

        $this->replaceProducts($store, $records);

        return $this->finish($store);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchCards(WbClient $client, ?SyncRecorder $recorder): array
    {
        $cards = [];
        $updatedAt = '';
        $nmId = 0;
        $pages = 0;

        do {
            $result = $client->cardsList([
                'cursor' => [
                    'limit' => self::CARD_PAGE_SIZE,
                    'updatedAt' => $updatedAt,
                    'nmID' => $nmId,
                ],
                'filter' => ['withPhoto' => -1],
                'sort' => ['ascending' => true],
            ]);

            $page = $result['cards'];

            foreach ($page as $card) {
                if (! is_array($card)) {
                    continue;
                }

                $cardNmId = (string) ($card['nmID'] ?? '');

                if ($cardNmId === '') {
                    continue;
                }

                $cards[$cardNmId] = $card;
            }

            $cursor = $result['cursor'];
            $nextUpdatedAt = isset($cursor['updatedAt']) ? (string) $cursor['updatedAt'] : '';
            $nextNmId = (int) ($cursor['nmID'] ?? 0);
            $total = (int) ($cursor['total'] ?? count($page));

            $recorder?->progress($nextUpdatedAt !== '' ? $nextUpdatedAt : null, count($cards));
            $pages++;

            if ($page === [] || $total < self::CARD_PAGE_SIZE) {
                break;
            }

            if ($nextUpdatedAt === $updatedAt && $nextNmId === $nmId) {
                break;
            }

            $updatedAt = $nextUpdatedAt;
            $nmId = $nextNmId;
        } while ($pages < 1000);

        return array_values($cards);
    }

    /**
     * @return array<string, array{price: float|null, old_price: float|null, net_price: float|null, currency: string|null}>
     */
    private function fetchPrices(WbClient $client, ?SyncRecorder $recorder): array
    {
        $prices = [];
        $offset = 0;
        $pages = 0;

        do {
            $goods = $client->goodsPrices(self::PRICE_PAGE_SIZE, $offset);

            foreach ($goods as $good) {
                if (! is_array($good)) {
                    continue;
                }

                $goodNmId = (string) ($good['nmID'] ?? '');

                if ($goodNmId === '') {
                    continue;
                }

                $sizes = is_array($good['sizes'] ?? null) ? $good['sizes'] : [];
                $size = is_array($sizes[0] ?? null) ? $sizes[0] : [];
                $price = $this->number($size['discountedPrice'] ?? null)
                    ?? $this->number($size['price'] ?? null);
                $oldPrice = $this->number($size['price'] ?? null);
                $netPrice = $this->number($size['clubDiscountedPrice'] ?? null)
                    ?? $this->number($size['discountedPrice'] ?? null);
                $currency = $good['currencyIsoCode4217'] ?? null;

                $prices[$goodNmId] = [
                    'price' => $price,
                    'old_price' => $oldPrice,
                    'net_price' => $netPrice,
                    'currency' => is_string($currency) && $currency !== '' ? $currency : null,
                ];
            }

            $count = count($goods);
            $offset += $count;
            $recorder?->progress((string) $offset, count($prices));
            $pages++;
        } while ($count === self::PRICE_PAGE_SIZE && $pages < 1000);

        return $prices;
    }

    /**
     * @param  array<string, mixed>  $card
     * @param  array<string, array{price: float|null, old_price: float|null, net_price: float|null, currency: string|null}>  $prices
     * @return array<string, mixed>
     */
    private function normalizeProduct(Seller $store, array $card, array $prices, Carbon $now): array
    {
        $nmId = (string) ($card['nmID'] ?? '');
        $offerId = filled($card['vendorCode'] ?? null) ? (string) $card['vendorCode'] : null;
        $price = $prices[$nmId] ?? [];
        $images = $this->images($card['photos'] ?? []);
        $sizes = is_array($card['sizes'] ?? null) ? $card['sizes'] : [];
        $barcodes = $this->barcodes($sizes);
        $characteristics = is_array($card['characteristics'] ?? null) ? array_values($card['characteristics']) : [];
        $description = isset($card['description']) ? (string) $card['description'] : '';
        $video = is_string($card['video'] ?? null) ? trim((string) $card['video']) : '';
        $hasVideo = $video !== '';

        $record = [
            'seller_id' => $store->id,
            'marketplace' => 'wildberries',
            'external_product_id' => $nmId,
            'offer_id' => $offerId,
            'sku' => $nmId,
            'name' => filled($card['title'] ?? null)
                ? (string) $card['title']
                : ($offerId ?: $nmId),
            'category_id' => filled($card['subjectID'] ?? null) ? (string) $card['subjectID'] : null,
            'category_name' => filled($card['subjectName'] ?? null) ? (string) $card['subjectName'] : null,
            'brand' => filled($card['brand'] ?? null) ? (string) $card['brand'] : null,
            'currency' => $price['currency'] ?? ($store->currency_code ?: 'RUB'),
            'photo_count' => count($images),
            'video_count' => $hasVideo ? 1 : 0,
            'description_length' => mb_strlen($description),
            'characteristics_count' => count($characteristics),
            'description' => $description !== '' ? $description : null,
            'images' => $images,
            'barcodes' => $barcodes,
            'attributes' => $characteristics,
            'raw' => $card,
            'has_photo' => $images !== [],
            'has_barcode' => $barcodes !== [],
            'has_video' => $hasVideo,
            'has_seo_title' => false,
            'has_seo_description' => false,
            'archived' => false,
            'is_present' => true,
            'status' => 'active',
            'synced_at' => $now,
        ];

        if ($price !== []) {
            $record['price'] = $price['price'] ?? null;
            $record['old_price'] = $price['old_price'] ?? null;
            $record['net_price'] = $price['net_price'] ?? null;
            $record['price_synced_at'] = $now;
        }

        return $record;
    }

    /**
     * @return list<string>
     */
    private function images(mixed $photos): array
    {
        if (! is_array($photos)) {
            return [];
        }

        $images = [];

        foreach ($photos as $photo) {
            if (is_string($photo) && trim($photo) !== '') {
                $images[] = trim($photo);

                continue;
            }

            if (! is_array($photo)) {
                continue;
            }

            foreach (['big', 'c516x688', 'c246x328', 'square', 'tm'] as $key) {
                $url = $photo[$key] ?? null;

                if (is_string($url) && trim($url) !== '') {
                    $images[] = trim($url);

                    break;
                }
            }
        }

        return array_values(array_unique($images));
    }

    /**
     * @param  array<int, mixed>  $sizes
     * @return list<string>
     */
    private function barcodes(array $sizes): array
    {
        $barcodes = [];

        foreach ($sizes as $size) {
            if (! is_array($size) || ! is_array($size['skus'] ?? null)) {
                continue;
            }

            foreach ($size['skus'] as $sku) {
                if (is_scalar($sku) && trim((string) $sku) !== '') {
                    $barcodes[] = (string) $sku;
                }
            }
        }

        return array_values(array_unique($barcodes));
    }

    /**
     * @param  list<array<string, mixed>>  $records
     */
    private function replaceProducts(Seller $store, array $records): void
    {
        DB::transaction(function () use ($store, $records): void {
            Product::query()
                ->where('seller_id', $store->id)
                ->where('marketplace', 'wildberries')
                ->update(['is_present' => false]);

            foreach ($records as $record) {
                Product::query()->updateOrCreate(
                    [
                        'seller_id' => $store->id,
                        'marketplace' => 'wildberries',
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
                ->where('marketplace', 'wildberries')
                ->where('is_present', true)
                ->where('archived', false)
                ->count(),
            'synced_at' => $syncedAt->toDateTimeString(),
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
