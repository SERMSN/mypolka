<?php

use App\Jobs\RunOzonSync;
use App\Models\Product;
use App\Models\ProductPriceSnapshot;
use App\Models\ProductStockSnapshot;
use App\Models\Seller;
use App\Models\SyncRun;
use App\Models\User;
use App\Services\Cabinet\CabinetAnalyticsService;
use App\Services\Cabinet\CabinetDataService;
use App\Services\Ozon\OzonPriceSyncService;
use App\Services\Ozon\OzonStockSyncService;
use App\Services\Ozon\OzonSyncDispatcher;
use App\Services\Ozon\OzonSyncRunner;
use App\Support\Cabinet\CabinetPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

function priceStockStore(User $user, array $overrides = []): Seller
{
    return $user->stores()->create(array_merge([
        'store_name' => 'Ozon Prices and Stocks',
        'marketplace' => 'ozon',
        'data_source' => 'ozon',
        'client_id' => '1000001',
        'api_key' => 'mock-ozon-api-key',
        'connection_status' => 'connected',
    ], $overrides));
}

function priceStockProduct(Seller $store, array $overrides = []): Product
{
    return Product::query()->create(array_merge([
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'external_product_id' => '100001',
        'offer_id' => 'AUD-PRO',
        'sku' => '500001',
        'name' => 'Wireless Earbuds Pro',
        'price' => 5000,
        'stock_available' => 0,
        'status' => 'active',
        'is_present' => true,
    ], $overrides));
}

function priceStockPriceItem(string $productId, float $price, array $overrides = []): array
{
    return array_merge([
        'product_id' => (int) $productId,
        'offer_id' => 'AUD-PRO',
        'price' => [
            'currency_code' => 'RUB',
            'price' => $price,
            'old_price' => $price + 1000,
            'min_price' => $price - 500,
            'net_price' => $price - 300,
        ],
        'price_indexes' => ['color_index' => 'GREEN'],
        'commissions' => ['sales_percent_fbo' => 15, 'sales_percent_fbs' => 15],
        'acquiring' => 1.5,
    ], $overrides);
}

function priceStockTotalItem(
    string $productId,
    int $fboPresent,
    int $fbsPresent,
    int $fboReserved = 0,
    int $fbsReserved = 0,
): array {
    return [
        'product_id' => (int) $productId,
        'offer_id' => 'AUD-PRO',
        'stocks' => [
            ['type' => 'FBO', 'present' => $fboPresent, 'reserved' => $fboReserved],
            ['type' => 'FBS', 'present' => $fbsPresent, 'reserved' => $fbsReserved],
        ],
    ];
}

function priceStockWarehouseRow(
    string $productId,
    string $sku,
    int $warehouseId,
    string $warehouseName,
    int $present,
    int $reserved,
    ?int $freeStock = null,
): array {
    $row = [
        'product_id' => (int) $productId,
        'offer_id' => 'AUD-PRO',
        'sku' => (int) $sku,
        'warehouse_id' => $warehouseId,
        'warehouse_name' => $warehouseName,
        'present' => $present,
        'reserved' => $reserved,
    ];

    if ($freeStock !== null) {
        $row['free_stock'] = $freeStock;
    }

    return $row;
}

function priceStockAnalyticsRow(
    string $sku,
    int $warehouseId,
    string $warehouseName,
    int $inTransit,
    float $idc,
    float $ads,
): array {
    return [
        'sku' => (int) $sku,
        'offer_id' => 'AUD-PRO',
        'warehouse_id' => $warehouseId,
        'warehouse_name' => $warehouseName,
        'transit_stock_count' => $inTransit,
        'available_stock_count' => 7,
        'valid_stock_count' => 8,
        'idc' => $idc,
        'ads' => $ads,
        'cluster_id' => 1,
        'cluster_name' => 'Moscow',
        'turnover_grade' => 'DEFICIT',
    ];
}

function fakePriceStockEndpoints(
    array|Closure $prices = [],
    array|Closure $stocks = [],
    array|Closure $fbs = [],
    array|Closure $fbo = [],
    array|Closure $analytics = [],
): void {
    Http::fake(function (Request $request) use ($prices, $stocks, $fbs, $fbo, $analytics) {
        $resolve = static fn ($value) => $value instanceof Closure ? $value() : $value;
        $path = parse_url($request->url(), PHP_URL_PATH);

        return match ($path) {
            '/v5/product/info/prices' => Http::response([
                'items' => $resolve($prices),
                'cursor' => '',
                'total' => count($resolve($prices)),
            ]),
            '/v4/product/info/stocks' => Http::response([
                'items' => $resolve($stocks),
                'cursor' => '',
                'total' => count($resolve($stocks)),
            ]),
            '/v2/product/info/stocks-by-warehouse/fbs' => Http::response([
                'products' => $resolve($fbs),
                'cursor' => '',
                'has_next' => false,
            ]),
            '/v1/product/info/stocks-by-warehouse/fbo' => Http::response([
                'products' => $resolve($fbo),
                'cursor' => '',
                'has_next' => false,
            ]),
            '/v1/analytics/stocks' => Http::response(['items' => $resolve($analytics)]),
            default => Http::response(['message' => 'Unexpected Ozon endpoint: '.$path], 500),
        };
    });
}

test('the Ozon price sync updates the catalog and keeps one snapshot per day', function () {
    $user = User::factory()->create();
    $store = priceStockStore($user);
    $product = priceStockProduct($store);
    $price = 5590.0;

    fakePriceStockEndpoints(prices: function () use (&$price): array {
        return [priceStockPriceItem('100001', $price)];
    });

    $result = app(OzonPriceSyncService::class)->sync($store);

    expect($result['records'])->toBe(1);

    $product->refresh();

    expect((float) $product->price)->toBe(5590.0)
        ->and((float) $product->old_price)->toBe(6590.0)
        ->and((float) $product->min_price)->toBe(5090.0)
        ->and((float) $product->net_price)->toBe(5290.0)
        ->and($product->price_indexes)->toBe(['color_index' => 'GREEN'])
        ->and($product->commissions)->toBe(['sales_percent_fbo' => 15, 'sales_percent_fbs' => 15])
        ->and((float) $product->acquiring)->toBe(1.5)
        ->and($product->price_synced_at)->not->toBeNull();

    expect(ProductPriceSnapshot::query()->count())->toBe(1);

    $snapshot = ProductPriceSnapshot::query()->first();

    expect((float) $snapshot->price)->toBe(5590.0)
        ->and($snapshot->sku)->toBe('500001');

    $price = 5690.0;
    app(OzonPriceSyncService::class)->sync($store);

    expect(ProductPriceSnapshot::query()->count())->toBe(1)
        ->and((float) $product->fresh()->price)->toBe(5690.0)
        ->and((float) ProductPriceSnapshot::query()->first()->price)->toBe(5690.0);

    $this->travelTo(now()->addDay());
    $price = 5790.0;
    app(OzonPriceSyncService::class)->sync($store);

    expect(ProductPriceSnapshot::query()->count())->toBe(2)
        ->and((float) $product->fresh()->price)->toBe(5790.0);
});

test('the Ozon stock sync stores warehouse snapshots and aggregates totals', function () {
    $user = User::factory()->create();
    $store = priceStockStore($user);
    $product = priceStockProduct($store);

    $fbsRows = [
        priceStockWarehouseRow('100001', '500001', 201, 'Склад продавца (FBS)', 6, 1, 5),
        priceStockWarehouseRow('100001', '500001', 202, 'Склад FBS 2', 2, 0, 2),
    ];
    $fboRows = [
        priceStockWarehouseRow('100001', '500001', 101, 'Хоругвино (FBO)', 8, 1),
        priceStockWarehouseRow('100001', '500001', 102, 'СПб (FBO)', 4, 1),
    ];
    $analytics = [
        priceStockAnalyticsRow('500001', 101, 'Хоругвино (FBO)', 3, 25.0, 1.5),
        priceStockAnalyticsRow('500001', 102, 'СПб (FBO)', 1, 40.0, 1.0),
    ];
    $stockTotal = priceStockTotalItem('100001', 12, 6, 2, 1);

    fakePriceStockEndpoints(
        stocks: function () use (&$stockTotal): array {
            return [$stockTotal];
        },
        fbs: $fbsRows,
        fbo: $fboRows,
        analytics: $analytics,
    );

    $result = app(OzonStockSyncService::class)->sync($store);

    expect($result['records'])->toBe(4);

    $product->refresh();

    expect($product->stock_available)->toBe(15)
        ->and($product->stock_fbo)->toBe(10)
        ->and($product->stock_fbs)->toBe(5)
        ->and($product->in_transit)->toBe(4)
        ->and($product->status)->toBe('active')
        ->and($product->stock_synced_at)->not->toBeNull();

    expect(ProductStockSnapshot::query()->where('is_current', true)->count())->toBe(4);

    $fbo = ProductStockSnapshot::query()->where('warehouse_id', '101')->where('scheme', 'fbo')->first();

    expect($fbo)->not->toBeNull()
        ->and($fbo->present)->toBe(8)
        ->and($fbo->reserved)->toBe(1)
        ->and($fbo->available)->toBe(7)
        ->and($fbo->in_transit)->toBe(3)
        ->and((float) $fbo->idc)->toBe(25.0)
        ->and((float) $fbo->ads)->toBe(1.5)
        ->and($fbo->cluster_name)->toBe('Moscow')
        ->and($fbo->turnover_grade)->toBe('DEFICIT');

    $fbs = ProductStockSnapshot::query()->where('warehouse_id', '201')->first();

    expect($fbs)->not->toBeNull()
        ->and($fbs->scheme)->toBe('fbs')
        ->and($fbs->available)->toBe(5)
        ->and($fbs->in_transit)->toBe(0);

    $warehouses = app(CabinetDataService::class)->warehouses($store);

    expect($warehouses)->toHaveKeys(['201', '202', '101', '102']);

    $rows = app(CabinetAnalyticsService::class)->stockRows($store, CabinetPeriod::Month);

    expect($rows)->toHaveCount(4);

    $fbsRow = collect($rows)->first(fn (array $row): bool => $row['warehouse']['id'] === '201');

    expect($fbsRow)->not->toBeNull()
        ->and($fbsRow['available_raw'])->toBe(5)
        ->and($fbsRow['in_transit_raw'])->toBe(0);

    $stockTotal = priceStockTotalItem('100001', 14, 7, 2, 1);
    app(OzonStockSyncService::class)->sync($store);

    expect(ProductStockSnapshot::query()->count())->toBe(4)
        ->and($product->fresh()->stock_available)->toBe(18);

    $this->travelTo(now()->addDay());
    app(OzonStockSyncService::class)->sync($store);

    expect(ProductStockSnapshot::query()->count())->toBe(8)
        ->and(ProductStockSnapshot::query()->where('is_current', true)->count())->toBe(4);
});

test('the prices and stocks APIs expose Ozon snapshots', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = User::factory()->create();
    $store = priceStockStore($user);
    $product = priceStockProduct($store, ['price' => 600]);

    foreach ([
        ['2026-06-01', 500.0],
        ['2026-06-10', 550.0],
        ['2026-06-15', 600.0],
    ] as [$date, $price]) {
        ProductPriceSnapshot::query()->create([
            'product_id' => $product->id,
            'seller_id' => $store->id,
            'marketplace' => 'ozon',
            'external_product_id' => '100001',
            'sku' => '500001',
            'offer_id' => 'AUD-PRO',
            'snapshot_date' => $date,
            'price' => $price,
            'old_price' => $price + 1000,
            'min_price' => $price - 100,
            'net_price' => $price - 200,
            'currency' => 'RUB',
        ]);
    }

    ProductStockSnapshot::query()->create([
        'product_id' => $product->id,
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'external_product_id' => '100001',
        'sku' => '500001',
        'offer_id' => 'AUD-PRO',
        'warehouse_id' => '201',
        'warehouse_name' => 'Склад продавца (FBS)',
        'scheme' => 'fbs',
        'snapshot_date' => '2026-06-15',
        'present' => 6,
        'reserved' => 1,
        'available' => 5,
        'in_transit' => 0,
        'is_current' => true,
    ]);

    ProductStockSnapshot::query()->create([
        'product_id' => $product->id,
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'external_product_id' => '100001',
        'sku' => '500001',
        'offer_id' => 'AUD-PRO',
        'warehouse_id' => '101',
        'warehouse_name' => 'Хоругвино (FBO)',
        'scheme' => 'fbo',
        'snapshot_date' => '2026-06-15',
        'present' => 8,
        'reserved' => 1,
        'available' => 7,
        'in_transit' => 3,
        'is_current' => true,
    ]);

    $priceResponse = $this->actingAs($user)
        ->getJson('/api/cabinet/prices?period=month')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    expect($priceResponse->json('data.0.price_raw'))->toEqual(600.0)
        ->and($priceResponse->json('data.0.min_raw'))->toEqual(500.0)
        ->and($priceResponse->json('data.0.max_raw'))->toEqual(600.0)
        ->and($priceResponse->json('data.0.change_raw'))->toEqual(20.0);

    $history = $this->actingAs($user)
        ->getJson(route('api.cabinet.prices.history', ['listing' => 'ozon:500001']).'?period=month')
        ->assertOk();

    expect($history->json('data.min_raw'))->toEqual(500.0)
        ->and($history->json('data.max_raw'))->toEqual(600.0)
        ->and($history->json('data.history'))->toHaveCount(3);

    $stockResponse = $this->actingAs($user)
        ->getJson('/api/cabinet/stocks?period=month')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    $stockRows = collect($stockResponse->json('data'));

    expect($stockRows->firstWhere('warehouse.id', '201')['available_raw'])->toBe(5)
        ->and($stockRows->firstWhere('warehouse.id', '101')['in_transit_raw'])->toBe(3);

    $this->actingAs($user)
        ->getJson('/api/cabinet/stocks?period=month&warehouse=101')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.warehouse.id', '101');
});

test('the sync runner executes prices and stocks runs', function () {
    Queue::fake();
    $user = User::factory()->create();
    $store = priceStockStore($user);
    priceStockProduct($store);

    fakePriceStockEndpoints(
        prices: [priceStockPriceItem('100001', 5590.0)],
        stocks: [priceStockTotalItem('100001', 10, 5, 1, 1)],
        fbs: [priceStockWarehouseRow('100001', '500001', 201, 'Склад продавца (FBS)', 5, 1, 4)],
        fbo: [priceStockWarehouseRow('100001', '500001', 101, 'Хоругвино (FBO)', 10, 1)],
        analytics: [priceStockAnalyticsRow('500001', 101, 'Хоругвино (FBO)', 2, 20.0, 1.0)],
    );

    $priceRun = app(OzonSyncDispatcher::class)->dispatch($store, 'prices', 'manual');

    expect($priceRun)->not->toBeNull();

    (new RunOzonSync($priceRun->id))->handle(app(OzonSyncRunner::class));

    expect($priceRun->fresh()->status)->toBe(SyncRun::STATUS_SUCCESS)
        ->and(ProductPriceSnapshot::query()->count())->toBe(1);

    $stockRun = app(OzonSyncDispatcher::class)->dispatch($store, 'stocks', 'manual');

    expect($stockRun)->not->toBeNull();

    (new RunOzonSync($stockRun->id))->handle(app(OzonSyncRunner::class));

    expect($stockRun->fresh()->status)->toBe(SyncRun::STATUS_SUCCESS)
        ->and(ProductStockSnapshot::query()->count())->toBe(2);
});

test('the Ozon scheduler dispatches prices and stocks after catalog', function () {
    Queue::fake();
    $user = User::factory()->create();
    $store = priceStockStore($user);

    $catalog = SyncRun::query()->create([
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'type' => 'catalog',
        'mode' => 'initial',
        'status' => SyncRun::STATUS_SUCCESS,
        'records' => 1,
        'started_at' => now()->subHour(),
        'finished_at' => now()->subHour(),
    ]);
    $catalog->forceFill(['created_at' => now()->subHour()])->save();

    $this->artisan('ozon:sync-dispatch')->assertSuccessful();

    $priceRun = SyncRun::query()->where('seller_id', $store->id)->where('type', 'prices')->first();

    expect($priceRun)->not->toBeNull()
        ->and($priceRun->mode)->toBe('initial');

    $priceRun->forceFill([
        'status' => SyncRun::STATUS_SUCCESS,
        'finished_at' => now(),
    ])->save();

    $this->artisan('ozon:sync-dispatch')->assertSuccessful();

    $stockRun = SyncRun::query()->where('seller_id', $store->id)->where('type', 'stocks')->first();

    expect($stockRun)->not->toBeNull()
        ->and($stockRun->mode)->toBe('initial');
});
