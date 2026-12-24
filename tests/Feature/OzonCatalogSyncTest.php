<?php

use App\Models\Product;
use App\Models\User;
use App\Services\Ozon\OzonApiException;
use App\Services\Ozon\OzonCatalogSyncService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function catalogProduct(array $overrides = []): array
{
    $product = array_merge([
        'product_id' => '100001',
        'offer_id' => 'AUD-PRO',
        'sku' => '500001',
        'name' => 'Wireless Earbuds Pro',
        'category_id' => '17028922',
        'category_name' => 'Электроника',
        'type_id' => '91565',
        'type_name' => 'Наушники и колонки',
        'brand' => 'SoundLine',
        'price' => 5490.0,
        'old_price' => 6990.0,
        'min_price' => 4941.0,
        'images' => [
            'https://mock-ozon.local/images/500001-1.jpg',
            'https://mock-ozon.local/images/500001-2.jpg',
            'https://mock-ozon.local/images/500001-3.jpg',
            'https://mock-ozon.local/images/500001-4.jpg',
        ],
        'barcodes' => ['2000500001'],
        'description' => 'Беспроводные наушники с активным шумоподавлением и зарядным кейсом до 30 часов работы.',
        'rating' => 88.0,
        'video' => true,
        'stocks' => [
            ['source' => 'FBO', 'present' => 18, 'reserved' => 3],
            ['source' => 'FBO', 'present' => 7, 'reserved' => 1],
            ['source' => 'FBS', 'present' => 32, 'reserved' => 4],
        ],
        'archived' => false,
        'status' => 'active',
    ], $overrides);

    if ($overrides === [] || ! array_key_exists('description', $overrides)) {
        $product['description'] = str_repeat('Характеристика товара. ', 8);
    }

    return $product;
}

function fakeOzonCatalogProducts(array|Closure $products, bool $paginate = false): void
{
    Http::fake(function (Request $request) use ($products, $paginate) {
        $currentProducts = $products instanceof Closure ? $products() : $products;
        $listItems = array_map(static fn (array $product): array => [
            'product_id' => (int) $product['product_id'],
            'offer_id' => $product['offer_id'],
            'sku' => (int) $product['sku'],
            'has_fbo_stocks' => collect($product['stocks'])->contains(fn (array $stock): bool => $stock['source'] === 'FBO' && $stock['present'] > 0),
            'has_fbs_stocks' => collect($product['stocks'])->contains(fn (array $stock): bool => $stock['source'] === 'FBS' && $stock['present'] > 0),
            'archived' => $product['archived'],
        ], $currentProducts);

        $infoItems = array_map(static fn (array $product): array => [
            'id' => (int) $product['product_id'],
            'offer_id' => $product['offer_id'],
            'sku' => (int) $product['sku'],
            'name' => $product['name'],
            'images' => $product['images'],
            'barcodes' => $product['barcodes'],
            'description_category_id' => (int) $product['category_id'],
            'type_id' => (int) $product['type_id'],
            'price' => (string) $product['price'],
            'old_price' => (string) $product['old_price'],
            'min_price' => (string) $product['min_price'],
            'stocks' => ['has_stock' => true, 'stocks' => array_map(static fn (array $stock): array => [
                'present' => $stock['present'],
                'reserved' => $stock['reserved'],
                'shipment_type' => 'SHIPMENT_TYPE_GENERAL',
                'sku' => (int) $product['sku'],
                'source' => $stock['source'],
                'warehouse_ids' => [101],
            ], $product['stocks'])],
            'statuses' => ['status' => $product['status']],
            'is_archived' => $product['archived'],
        ], $currentProducts);

        $attributeItems = array_map(static fn (array $product): array => [
            'id' => (int) $product['product_id'],
            'images' => $product['images'],
            'barcodes' => $product['barcodes'],
            'attributes' => [
                ['id' => 85, 'values' => [['value' => $product['brand']]]],
                ['id' => 9048, 'values' => [['value' => $product['name']]]],
            ],
        ], $currentProducts);

        $categoryTree = [];
        foreach ($currentProducts as $product) {
            $categoryTree[$product['category_id']] = [
                'description_category_id' => (int) $product['category_id'],
                'category_name' => $product['category_name'],
                'type_id' => (int) $product['type_id'],
                'type_name' => $product['type_name'],
                'disabled' => false,
                'children' => [],
            ];
        }
        $path = parse_url($request->url(), PHP_URL_PATH);

        if ($path === '/v3/product/list') {
            if (! $paginate || $listItems === []) {
                return Http::response(['result' => [
                    'items' => $listItems,
                    'last_id' => '',
                    'total' => count($listItems),
                    'total_items' => count($listItems),
                ]]);
            }

            $lastId = (string) ($request->data()['last_id'] ?? '');
            $index = 0;
            if ($lastId !== '') {
                foreach ($listItems as $position => $item) {
                    if ((string) $item['product_id'] === $lastId) {
                        $index = $position + 1;
                        break;
                    }
                }
            }

            $item = $listItems[$index] ?? null;
            $nextId = isset($listItems[$index + 1]) ? (string) $listItems[$index]['product_id'] : '';

            return Http::response(['result' => [
                'items' => $item !== null ? [$item] : [],
                'last_id' => $item !== null ? $nextId : '',
                'total' => count($listItems),
                'total_items' => count($listItems),
            ]]);
        }

        if ($path === '/v3/product/info/list') {
            $ids = array_map('strval', $request->data()['product_id'] ?? []);

            return Http::response(['items' => array_values(array_filter(
                $infoItems,
                static fn (array $item): bool => in_array((string) $item['id'], $ids, true),
            ))]);
        }

        if ($path === '/v4/product/info/attributes') {
            $ids = array_map('strval', $request->data()['filter']['product_id'] ?? []);

            return Http::response([
                'result' => array_values(array_filter(
                    $attributeItems,
                    static fn (array $item): bool => in_array((string) $item['id'], $ids, true),
                )),
                'last_id' => '',
                'total' => count($attributeItems),
            ]);
        }

        if ($path === '/v1/product/info/description') {
            $productId = (string) ($request->data()['product_id'] ?? '');
            $offerId = (string) ($request->data()['offer_id'] ?? '');
            $product = collect($currentProducts)->first(
                static fn (array $product): bool => (string) $product['product_id'] === $productId
                    || (string) $product['offer_id'] === $offerId,
            );

            if ($product === null) {
                return Http::response(['message' => 'PRODUCT_NOT_FOUND'], 404);
            }

            return Http::response(['result' => [
                'id' => (int) $product['product_id'],
                'offer_id' => $product['offer_id'],
                'name' => $product['name'],
                'description' => $product['description'],
            ]]);
        }

        if ($path === '/v1/product/rating-by-sku') {
            $skus = array_map('strval', $request->data()['skus'] ?? []);

            return Http::response(['products' => array_values(array_map(
                static fn (array $product): array => [
                    'sku' => (int) $product['sku'],
                    'rating' => (float) $product['rating'],
                    'groups' => [
                        ['key' => 'media', 'conditions' => [
                            ['key' => 'media_images_2', 'fulfilled' => count($product['images']) >= 2],
                            ['key' => 'media_video', 'fulfilled' => (bool) $product['video']],
                        ]],
                    ],
                ],
                array_filter($currentProducts, static fn (array $product): bool => in_array((string) $product['sku'], $skus, true)),
            ))]);
        }

        if ($path === '/v1/description-category/tree') {
            return Http::response(['result' => array_values($categoryTree)]);
        }

        return Http::response(['message' => 'Not faked'], 404);
    });
}

function connectedCatalogStore(User $user, array $overrides = []): App\Models\Seller
{
    return $user->stores()->create(array_merge([
        'store_name' => 'Ozon Catalog Store',
        'marketplace' => 'ozon',
        'data_source' => 'ozon',
        'client_id' => '1000001',
        'api_key' => 'mock-ozon-api-key',
        'connection_status' => 'connected',
    ], $overrides));
}

test('catalog sync stores mapped Ozon products and is idempotent', function () {
    fakeOzonCatalogProducts([catalogProduct()]);
    $user = User::factory()->create();
    $store = connectedCatalogStore($user);

    $result = app(OzonCatalogSyncService::class)->sync($store);

    expect($result['products'])->toBe(1)
        ->and(Product::count())->toBe(1);

    $product = Product::first();

    expect($product->seller_id)->toBe($store->id)
        ->and($product->marketplace)->toBe('ozon')
        ->and($product->external_product_id)->toBe('100001')
        ->and($product->offer_id)->toBe('AUD-PRO')
        ->and($product->sku)->toBe('500001')
        ->and($product->name)->toBe('Wireless Earbuds Pro')
        ->and($product->category_id)->toBe('17028922')
        ->and($product->category_name)->toBe('Электроника')
        ->and($product->type_id)->toBe('91565')
        ->and($product->type_name)->toBe('Наушники и колонки')
        ->and($product->brand)->toBe('SoundLine')
        ->and((float) $product->price)->toBe(5490.0)
        ->and((float) $product->old_price)->toBe(6990.0)
        ->and($product->stock_available)->toBe(49)
        ->and($product->stock_fbo)->toBe(21)
        ->and($product->stock_fbs)->toBe(28)
        ->and($product->photo_count)->toBe(4)
        ->and($product->video_count)->toBe(1)
        ->and($product->has_video)->toBeTrue()
        ->and($product->has_photo)->toBeTrue()
        ->and($product->has_barcode)->toBeTrue()
        ->and($product->characteristics_count)->toBe(2)
        ->and((float) $product->content_rating)->toBe(88.0)
        ->and($product->description_length)->toBeGreaterThan(100)
        ->and($product->cost)->toBeNull()
        ->and($product->is_present)->toBeTrue()
        ->and($product->archived)->toBeFalse()
        ->and($product->status)->toBe('active')
        ->and($store->fresh()->last_synced_at)->not->toBeNull();

    fakeOzonCatalogProducts([catalogProduct()]);
    $second = app(OzonCatalogSyncService::class)->sync($store->fresh());

    expect($second['products'])->toBe(1)
        ->and(Product::count())->toBe(1);
});

test('products API shows synced Ozon products, handles pagination and hides archived items', function () {
    fakeOzonCatalogProducts([
        catalogProduct(),
        catalogProduct([
            'product_id' => '100002',
            'offer_id' => 'BAG-20L',
            'sku' => '500002',
            'name' => 'Everyday Backpack 20L',
            'category_id' => '17028927',
            'type_id' => '91570',
            'brand' => 'Trailhead',
            'rating' => 84.0,
            'video' => false,
            'archived' => true,
        ]),
    ], paginate: true);

    $user = User::factory()->create();
    $store = connectedCatalogStore($user);

    app(OzonCatalogSyncService::class)->sync($store);

    expect(Product::count())->toBe(2);

    $this->actingAs($user)
        ->getJson('/api/cabinet/products?period=month')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Wireless Earbuds Pro')
        ->assertJsonPath('data.0.sku', '500001')
        ->assertJsonPath('data.0.store', 'Ozon Catalog Store')
        ->assertJsonPath('data.0.cost', '—')
        ->assertJsonPath('data.0.margin', '—')
        ->assertJsonPath('data.0.status.key', 'active');
});

test('a later catalog sync marks missing products instead of deleting them', function () {
    $currentProducts = [
        catalogProduct(),
        catalogProduct([
            'product_id' => '100002',
            'offer_id' => 'BAG-20L',
            'sku' => '500002',
            'name' => 'Everyday Backpack 20L',
        ]),
    ];
    fakeOzonCatalogProducts(function () use (&$currentProducts): array {
        return $currentProducts;
    });
    $user = User::factory()->create();
    $store = connectedCatalogStore($user);
    $sync = app(OzonCatalogSyncService::class);

    $sync->sync($store);
    expect(Product::where('is_present', true)->count())->toBe(2);

    $currentProducts = [catalogProduct()];
    $result = $sync->sync($store->fresh());

    expect($result['products'])->toBe(1)
        ->and(Product::count())->toBe(2)
        ->and(Product::where('external_product_id', '100001')->first()->is_present)->toBeTrue()
        ->and(Product::where('external_product_id', '100002')->first()->is_present)->toBeFalse();
});

test('the store sync route requires a connected Ozon store and ownership', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $connected = connectedCatalogStore($owner);
    $unchecked = connectedCatalogStore($owner, ['store_name' => 'Unchecked', 'connection_status' => 'unchecked']);
    $demo = $owner->stores()->create([
        'store_name' => 'Demo Ozon',
        'marketplace' => 'ozon',
        'data_source' => 'demo',
    ]);

    Http::fake();

    $this->actingAs($owner)
        ->post(route('stores.sync-catalog', $unchecked))
        ->assertRedirect(route('stores.index'))
        ->assertSessionHas('error', __('mypolka.stores.syncCatalog.connectFirst'));

    $this->actingAs($owner)
        ->post(route('stores.sync-catalog', $demo))
        ->assertRedirect(route('stores.index'))
        ->assertSessionHas('error', __('mypolka.stores.syncCatalog.unsupported'));

    $this->actingAs($other)
        ->post(route('stores.sync-catalog', $connected))
        ->assertNotFound();
});

test('the store sync route syncs a connected Ozon store and reports the count', function () {
    fakeOzonCatalogProducts([catalogProduct()]);
    $user = User::factory()->create();
    $store = connectedCatalogStore($user);

    $this->actingAs($user)
        ->post(route('stores.sync-catalog', $store))
        ->assertRedirect(route('stores.index'))
        ->assertSessionHas('status', __('mypolka.stores.syncCatalog.success', ['count' => 1]));

    expect(Product::count())->toBe(1)
        ->and($store->fresh()->last_synced_at)->not->toBeNull();
});

test('catalog sync rejects stores without Ozon credentials', function () {
    $user = User::factory()->create();
    $store = connectedCatalogStore($user, ['client_id' => null, 'api_key' => null]);

    expect(fn () => app(OzonCatalogSyncService::class)->sync($store))
        ->toThrow(OzonApiException::class);
});

test('the artisan command syncs a connected Ozon store', function () {
    fakeOzonCatalogProducts([catalogProduct()]);
    $user = User::factory()->create();
    $store = connectedCatalogStore($user);

    $this->artisan('ozon:sync-catalog', ['store' => (string) $store->id])
        ->assertSuccessful();

    expect(Product::count())->toBe(1);
});

test('an Ozon source store stays empty without demo catalog or reviews before sync', function () {
    $user = User::factory()->create();
    $store = connectedCatalogStore($user, ['connection_status' => 'unchecked']);

    $this->actingAs($user)
        ->getJson('/api/cabinet/products?period=month')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    $this->actingAs($user)
        ->getJson('/api/cabinet/reviews?period=month')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    expect(Product::count())->toBe(0);
});
