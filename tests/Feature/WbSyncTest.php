<?php

use App\Jobs\RunWbSync;
use App\Models\AdCampaign;
use App\Models\AdCampaignStat;
use App\Models\FinanceAccrual;
use App\Models\FinanceBalance;
use App\Models\MarketplaceReturn;
use App\Models\MarketplaceReview;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductPriceSnapshot;
use App\Models\ProductStockSnapshot;
use App\Models\Seller;
use App\Models\SyncRun;
use App\Models\User;
use App\Services\Sync\SyncRecorder;
use App\Services\Wb\WbAdvertisingSyncService;
use App\Services\Wb\WbApiException;
use App\Services\Wb\WbCatalogSyncService;
use App\Services\Wb\WbConnectionService;
use App\Services\Wb\WbFinanceSyncService;
use App\Services\Wb\WbOrderSyncService;
use App\Services\Wb\WbPriceSyncService;
use App\Services\Wb\WbRatingSyncService;
use App\Services\Wb\WbReturnSyncService;
use App\Services\Wb\WbReviewSyncService;
use App\Services\Wb\WbStockSyncService;
use App\Services\Wb\WbSyncDispatcher;
use App\Services\Wb\WbSyncRunner;
use App\Services\Wb\WbSyncScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

function wbSyncConfig(): void
{
    config([
        'wb.base_urls.common' => 'http://wb-common.test',
        'wb.base_urls.content' => 'http://wb-content.test',
        'wb.base_urls.prices' => 'http://wb-prices.test',
        'wb.base_urls.marketplace' => 'http://wb-marketplace.test',
        'wb.base_urls.analytics' => 'http://wb-analytics.test',
        'wb.base_urls.finance' => 'http://wb-finance.test',
        'wb.base_urls.returns' => 'http://wb-returns.test',
        'wb.base_urls.promotion' => 'http://wb-promotion.test',
        'wb.base_urls.feedbacks' => 'http://wb-feedbacks.test',
        'wb.base_urls.statistics' => 'http://wb-statistics.test',
    ]);
}

function wbSyncToken(array $overrides = []): string
{
    $encode = static fn (array $value): string => rtrim(
        strtr(base64_encode(json_encode($value)), '+/', '-_'),
        '=',
    );
    $payload = array_merge([
        'acc' => 3,
        's' => 2 | 4 | 8 | 16 | 32 | 64 | 128 | 2048 | 8192,
        'exp' => now()->addDays(180)->getTimestamp(),
        'sid' => '11111111-1111-4111-8111-111111111111',
        'id' => 'wb-sync-jti',
        'c' => 1,
        't' => 1,
        'for' => 'self',
    ], $overrides);

    return $encode(['alg' => 'HS256', 'typ' => 'JWT']).'.'.$encode($payload).'.wb-sync-signature';
}

function wbSyncStore(User $user, array $overrides = []): Seller
{
    return $user->stores()->create(array_merge([
        'store_name' => 'WB Sync Store',
        'marketplace' => 'wildberries',
        'data_source' => 'wb',
        'api_key' => 'wb-sync-token',
        'connection_status' => 'connected',
    ], $overrides));
}

function wbSyncProduct(
    Seller $store,
    string $nmId,
    string $offerId,
    string $name,
    float $price,
    array $overrides = [],
): Product {
    return Product::query()->create(array_merge([
        'seller_id' => $store->id,
        'marketplace' => 'wildberries',
        'external_product_id' => $nmId,
        'offer_id' => $offerId,
        'sku' => $nmId,
        'name' => $name,
        'price' => $price,
        'raw' => ['nmID' => (int) $nmId, 'title' => $name],
        'status' => 'active',
        'is_present' => true,
    ], $overrides));
}

function wbSyncCard(string $nmId = '200001', string $offerId = 'WB-TEST-1'): array
{
    return [
        'nmID' => (int) $nmId,
        'imtID' => 500001,
        'nmUUID' => 'wb-uuid-1',
        'subjectID' => 28028921,
        'subjectName' => 'Средства для мытья полов',
        'vendorCode' => $offerId,
        'brand' => 'CleanHome',
        'title' => 'Средство для мытья полов · 1 л',
        'description' => 'Концентрированное средство для уборки.',
        'photos' => [
            ['big' => 'https://wb.test/media/1.jpg', 'square' => 'https://wb.test/media/1-square.jpg'],
        ],
        'video' => 'https://wb.test/video/1.mp4',
        'characteristics' => [
            ['id' => 14100, 'name' => 'Назначение', 'value' => 'Полы'],
            ['id' => 14101, 'name' => 'Объём', 'value' => '1 л'],
        ],
        'sizes' => [
            ['chrtID' => 700001, 'techSize' => '1 л', 'skus' => ['900001']],
        ],
        'tags' => [],
        'dimensions' => ['length' => 10, 'width' => 8, 'height' => 4, 'weightBrutto' => 0.3],
        'createdAt' => '2026-10-01T10:00:00Z',
        'updatedAt' => '2027-01-09T10:00:00Z',
    ];
}

function wbSyncGood(string $nmId = '200001', string $offerId = 'WB-TEST-1'): array
{
    return [
        'nmID' => (int) $nmId,
        'vendorCode' => $offerId,
        'currencyIsoCode4217' => 'RUB',
        'discount' => 20,
        'clubDiscount' => 5,
        'sizes' => [
            [
                'sizeID' => 700001,
                'price' => 1000,
                'discountedPrice' => 800,
                'clubDiscountedPrice' => 760,
                'techSizeName' => '1 л',
            ],
        ],
    ];
}

function wbSyncFakeCatalog(): void
{
    Http::fake([
        '*/content/v2/get/cards/list' => Http::response([
            'cards' => [wbSyncCard()],
            'cursor' => ['updatedAt' => '2027-01-09T10:00:00Z', 'nmID' => 200001, 'total' => 1],
        ]),
        '*/api/v2/list/goods/filter*' => Http::response([
            'data' => ['listGoods' => [wbSyncGood()]],
            'error' => false,
            'errorText' => '',
        ]),
    ]);
}

test('the WB connection service stores seller info and token categories', function () {
    wbSyncConfig();
    $token = wbSyncToken();
    Http::fake([
        '*/ping' => Http::response(['Status' => 'OK', 'TS' => '2027-01-01T10:00:00Z']),
        '*/api/v1/seller-info' => Http::response([
            'name' => 'WB Home Mock',
            'sid' => '11111111-1111-4111-8111-111111111111',
            'tin' => '7700000001',
            'country' => 'ru',
        ]),
    ]);
    $user = User::factory()->create();
    $store = wbSyncStore($user, ['api_key' => $token]);

    $result = app(WbConnectionService::class)->check($store);

    $store->refresh();

    expect($result['ok'])->toBeTrue()
        ->and($store->connection_status)->toBe('connected')
        ->and($store->connection_error)->toBeNull()
        ->and($store->connection_checked_at)->not->toBeNull()
        ->and($store->store_name)->toBe('WB Home Mock')
        ->and($store->ozon_company_name)->toBe('WB Home Mock')
        ->and($store->currency_code)->toBe('RUB')
        ->and($store->reviews_unavailable)->toBeFalse()
        ->and($store->api_key_expires_at)->not->toBeNull()
        ->and($store->roles_checked_at)->not->toBeNull()
        ->and($store->api_methods)->toBe([
            'content',
            'analytics',
            'prices',
            'marketplace',
            'statistics',
            'promotion',
            'questions',
            'returns',
            'finance',
        ])
        ->and($store->reviewReadAvailable())->toBeTrue()
        ->and($store->reviewReplyAvailable())->toBeTrue();

    Http::assertSent(fn (Request $request): bool => $request->url() === 'http://wb-common.test/ping'
        && $request->hasHeader('Authorization', $token));
    Http::assertSent(fn (Request $request): bool => $request->url() === 'http://wb-common.test/api/v1/seller-info'
        && $request->hasHeader('Authorization', $token));
});

test('the WB connection service rejects unsupported stores and missing credentials', function () {
    wbSyncConfig();
    Http::fake();
    $user = User::factory()->create();
    $ozonStore = $user->stores()->create([
        'store_name' => 'Ozon Store',
        'marketplace' => 'ozon',
        'data_source' => 'ozon',
        'api_key' => 'ozon-token',
    ]);
    $wbStore = wbSyncStore($user, ['api_key' => null]);

    $unsupported = app(WbConnectionService::class)->check($ozonStore);
    $missing = app(WbConnectionService::class)->check($wbStore);

    expect($unsupported['ok'])->toBeFalse()
        ->and($unsupported['message'])->toBe(__('mypolka.stores.connection.unsupported'))
        ->and($missing['ok'])->toBeFalse()
        ->and($missing['message'])->toBe(__('mypolka.stores.connection.missingCredentials'))
        ->and($wbStore->fresh()->connection_status)->toBe('error')
        ->and($wbStore->fresh()->connection_error)->toBe(__('mypolka.stores.connection.missingCredentials'));

    Http::assertNothingSent();
});

test('the WB catalog sync stores cards, prices and content fields', function () {
    wbSyncConfig();
    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00:00', 'UTC'));
    wbSyncFakeCatalog();
    $user = User::factory()->create();
    $store = wbSyncStore($user);

    $result = app(WbCatalogSyncService::class)->sync($store);

    $product = Product::query()->first();
    $store->refresh();

    expect($result['products'])->toBe(1)
        ->and($product)->not->toBeNull()
        ->and($product->seller_id)->toBe($store->id)
        ->and($product->marketplace)->toBe('wildberries')
        ->and($product->external_product_id)->toBe('200001')
        ->and($product->sku)->toBe('200001')
        ->and($product->offer_id)->toBe('WB-TEST-1')
        ->and($product->name)->toBe('Средство для мытья полов · 1 л')
        ->and($product->brand)->toBe('CleanHome')
        ->and($product->category_id)->toBe('28028921')
        ->and($product->category_name)->toBe('Средства для мытья полов')
        ->and((float) $product->price)->toBe(800.0)
        ->and((float) $product->old_price)->toBe(1000.0)
        ->and((float) $product->net_price)->toBe(760.0)
        ->and($product->currency)->toBe('RUB')
        ->and($product->images)->toBe(['https://wb.test/media/1.jpg'])
        ->and($product->barcodes)->toBe(['900001'])
        ->and($product->photo_count)->toBe(1)
        ->and($product->video_count)->toBe(1)
        ->and($product->characteristics_count)->toBe(2)
        ->and((int) $product->description_length)->toBe(mb_strlen('Концентрированное средство для уборки.'))
        ->and($product->has_photo)->toBeTrue()
        ->and($product->has_video)->toBeTrue()
        ->and($product->has_barcode)->toBeTrue()
        ->and($product->raw['nmID'])->toBe(200001)
        ->and($product->synced_at)->not->toBeNull()
        ->and($store->last_synced_at)->not->toBeNull();

    Http::assertSent(function (Request $request): bool {
        $data = $request->data();

        return str_ends_with($request->url(), '/content/v2/get/cards/list')
            && data_get($data, 'settings.cursor.limit') === 100
            && data_get($data, 'settings.sort.ascending') === true
            && $request->hasHeader('Authorization', 'wb-sync-token');
    });
});

test('the WB order sync merges the feed and FBS details', function () {
    wbSyncConfig();
    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00:00', 'UTC'));
    $user = User::factory()->create();
    $store = wbSyncStore($user);
    wbSyncProduct($store, '200001', 'WB-TEST-1', 'My WB Product', 800.0);

    $buyoutSrid = '7000000000000000001.1.0';
    $returnSrid = '7000000000000000002.1.0';
    $cancelSrid = '7000000000000000003.1.0';

    $feedBuyout = [
        'nmId' => 200001,
        'chrtId' => 700001,
        'srid' => $buyoutSrid,
        'createdAt' => '2027-01-08T10:00:00Z',
        'updatedAt' => '2027-01-09T10:00:00Z',
        'status' => 'buyout',
        'warehouseName' => 'Склад продавца',
        'warehouseRegion' => 'Москва',
        'isMp' => true,
        'destinationCity' => 'Москва',
        'sellerPrice' => 800.0,
        'isB2b' => false,
    ];
    $feedReturn = array_merge($feedBuyout, [
        'srid' => $returnSrid,
        'status' => 'return',
        'warehouseName' => 'Склад WB РФ',
        'isMp' => false,
        'sellerPrice' => 500.0,
    ]);
    $feedCancel = array_merge($feedBuyout, [
        'srid' => $cancelSrid,
        'status' => 'cancel',
        'cancelType' => 'app',
        'sellerPrice' => 300.0,
    ]);
    $fbsBuyout = [
        'id' => 5000001,
        'rid' => $buyoutSrid,
        'orderUid' => '700000001_abcdef',
        'article' => 'WB-TEST-1',
        'createdAt' => '2027-01-08T10:00:00Z',
        'nmId' => 200001,
        'chrtId' => 700001,
        'warehouseId' => 300001,
        'officeId' => 400001,
        'price' => 80000,
        'salePrice' => 80000,
        'finalPrice' => 80000,
        'deliveryType' => 'fbs',
    ];

    $fake = static function (array $feedOrders) use ($fbsBuyout): void {
        Http::fake([
            '*/api/analytics/v1/order-feed' => Http::response([
                'snapshotTime' => '2027-01-10T12:00:00Z',
                'currency' => 'RUB',
                'orders' => $feedOrders,
            ]),
            '*/api/v3/orders*' => Http::response(['next' => 0, 'orders' => [$fbsBuyout]]),
        ]);
    };

    $fake([$feedBuyout, $feedReturn, $feedCancel]);
    $result = app(WbOrderSyncService::class)->sync($store);

    expect($result['records'])->toBe(3)
        ->and(Order::query()->count())->toBe(3);

    $buyout = Order::query()->where('order_number', $buyoutSrid)->first();
    $returned = Order::query()->where('order_number', $returnSrid)->first();
    $cancelled = Order::query()->where('order_number', $cancelSrid)->first();

    expect($buyout)->not->toBeNull()
        ->and($buyout->marketplace)->toBe('wildberries')
        ->and($buyout->status)->toBe('delivered')
        ->and($buyout->scheme)->toBe('fbs')
        ->and($buyout->external_order_number)->toBe('5000001')
        ->and($buyout->external_order_id)->toBe('700000001_abcdef')
        ->and($buyout->warehouse)->toBe('Склад продавца')
        ->and($buyout->warehouse_id)->toBe('300001')
        ->and((float) $buyout->total)->toBe(800.0)
        ->and($buyout->items_count)->toBe(1)
        ->and($buyout->ordered_at->toDateTimeString())->toBe('2027-01-08 10:00:00')
        ->and($buyout->raw_payload['orderFeed']['srid'])->toBe($buyoutSrid)
        ->and($buyout->raw_payload['fbs']['id'])->toBe(5000001);

    $item = $buyout->items()->first();

    expect($item)->not->toBeNull()
        ->and($item->sku)->toBe('200001')
        ->and($item->offer_id)->toBe('WB-TEST-1')
        ->and($item->product_name)->toBe('My WB Product')
        ->and($item->quantity)->toBe(1)
        ->and((float) $item->price)->toBe(800.0);

    expect($returned)->not->toBeNull()
        ->and($returned->status)->toBe('returned')
        ->and($returned->scheme)->toBe('fbo')
        ->and($returned->external_order_number)->toBeNull()
        ->and((float) $returned->total)->toBe(500.0);

    expect($cancelled)->not->toBeNull()
        ->and($cancelled->status)->toBe('cancelled')
        ->and((float) $cancelled->total)->toBe(300.0);

    Http::assertSent(function (Request $request): bool {
        return str_ends_with($request->url(), '/api/analytics/v1/order-feed')
            && data_get($request->data(), 'pagination.limit') === 1000
            && data_get($request->data(), 'selectedPeriod.start') !== null
            && data_get($request->data(), 'selectedPeriod.end') !== null;
    });
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/api/v3/orders?')
        && str_contains($request->url(), 'limit=1000')
        && str_contains($request->url(), 'next=0'));

});

test('the WB order sync never regresses a returned order', function () {
    wbSyncConfig();
    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00:00', 'UTC'));
    $user = User::factory()->create();
    $store = wbSyncStore($user);
    $srid = '7000000000000000002.1.0';
    $order = Order::query()->create([
        'seller_id' => $store->id,
        'order_number' => $srid,
        'marketplace' => 'wildberries',
        'status' => 'returned',
        'total' => 500.0,
        'items_count' => 1,
        'ordered_at' => '2027-01-08 10:00:00',
    ]);

    Http::fake([
        '*/api/analytics/v1/order-feed' => Http::response([
            'snapshotTime' => '2027-01-10T12:00:00Z',
            'currency' => 'RUB',
            'orders' => [
                [
                    'nmId' => 200001,
                    'chrtId' => 700001,
                    'srid' => $srid,
                    'createdAt' => '2027-01-08T10:00:00Z',
                    'updatedAt' => '2027-01-09T10:00:00Z',
                    'status' => 'buyout',
                    'warehouseName' => 'Склад WB РФ',
                    'isMp' => false,
                    'sellerPrice' => 500.0,
                ],
            ],
        ]),
        '*/api/v3/orders*' => Http::response(['next' => 0, 'orders' => []]),
    ]);

    app(WbOrderSyncService::class)->sync($store);

    expect(Order::query()->count())->toBe(1)
        ->and($order->fresh()->status)->toBe('returned');
});

test('the WB finance sync stores idempotent accrual components and the account balance', function () {
    wbSyncConfig();
    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00:00', 'UTC'));
    $user = User::factory()->create();
    $store = wbSyncStore($user);
    wbSyncProduct($store, '200001', 'WB-TEST-1', 'My WB Product', 800.0);

    $saleRow = [
        'reportId' => 800001,
        'rrdId' => 1,
        'srid' => '7000000000000000001.1.0',
        'orderUid' => '700000001_abcdef',
        'nmId' => 200001,
        'title' => 'My WB Product',
        'docTypeName' => 'Продажа',
        'saleDt' => '2027-01-05T10:00:00Z',
        'rrDate' => '2027-01-05',
        'quantity' => 1,
        'currency' => 'RUB',
        'retailPrice' => '1000.00',
        'retailPriceWithDisc' => '900.00',
        'retailAmount' => '900.00',
        'ppvzSalesCommission' => '135.00',
        'deliveryService' => '59.00',
        'paidStorage' => '5.00',
        'acquiringFee' => '18.00',
        'penalty' => '0.00',
        'deduction' => '0.00',
        'additionalPayment' => '0.00',
    ];
    $returnRow = array_merge($saleRow, [
        'rrdId' => 2,
        'srid' => '7000000000000000002.1.0',
        'docTypeName' => 'Возврат',
        'saleDt' => '2027-01-06T10:00:00Z',
        'rrDate' => '2027-01-06',
        'retailAmount' => '-450.00',
        'ppvzSalesCommission' => '-67.50',
        'deliveryService' => '-59.00',
        'paidStorage' => '-5.00',
        'acquiringFee' => '-9.00',
    ]);

    Http::fake([
        '*/api/finance/v1/sales-reports/list' => Http::response([
            [
                'reportId' => 800001,
                'dateFrom' => '2027-01-05',
                'dateTo' => '2027-01-06',
                'currency' => 'RUB',
                'reportType' => 1,
            ],
        ]),
        '*/api/finance/v1/sales-reports/detailed/800001' => function (Request $request) use ($saleRow, $returnRow) {
            $rrdId = (int) ($request->data()['rrdId'] ?? 0);

            return $rrdId === 0
                ? Http::response([$saleRow, $returnRow])
                : Http::response('', 204);
        },
        '*/api/v1/account/balance' => Http::response([
            'currency' => 'RUB',
            'current' => 12345.67,
            'for_withdraw' => 2345.67,
        ]),
    ]);

    $first = app(WbFinanceSyncService::class)->sync($store);
    $second = app(WbFinanceSyncService::class)->sync($store);

    expect($first['records'])->toBe(10)
        ->and($second['records'])->toBe(10)
        ->and(FinanceAccrual::query()->count())->toBe(10)
        ->and(FinanceBalance::query()->count())->toBe(1);

    $sale = FinanceAccrual::query()
        ->where('category', 'sale')
        ->where('posting_number', '7000000000000000001.1.0')
        ->first();
    $refund = FinanceAccrual::query()->where('category', 'refund')->first();
    $commission = FinanceAccrual::query()
        ->where('category', 'commission')
        ->where('posting_number', '7000000000000000001.1.0')
        ->first();

    expect($sale)->not->toBeNull()
        ->and($sale->marketplace)->toBe('wildberries')
        ->and((float) $sale->amount)->toBe(900.0)
        ->and($sale->sku)->toBe('200001')
        ->and($sale->type_name)->toBe('Продажа')
        ->and($sale->accrual_date->toDateString())->toBe('2027-01-05')
        ->and($sale->external_key)->toStartWith('wb:')
        ->and($sale->raw_payload['rrdId'])->toBe(1);

    expect($refund)->not->toBeNull()
        ->and((float) $refund->amount)->toBe(-450.0)
        ->and($refund->posting_number)->toBe('7000000000000000002.1.0');

    expect($commission)->not->toBeNull()
        ->and((float) $commission->amount)->toBe(135.0)
        ->and($commission->type_name)->toBe('ppvzSalesCommission');

    $balance = FinanceBalance::query()->first();

    expect($balance)->not->toBeNull()
        ->and($balance->marketplace)->toBe('wildberries')
        ->and((float) $balance->closing_balance)->toBe(12345.67)
        ->and((float) $balance->accrued)->toBe(2345.67)
        ->and($balance->currency)->toBe('RUB')
        ->and($balance->raw_payload['current'])->toBe(12345.67)
        ->and($balance->fetched_at)->not->toBeNull();
});

test('the WB advertising sync maps campaigns, budgets and aggregated daily stats', function () {
    wbSyncConfig();
    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00:00', 'UTC'));
    $user = User::factory()->create();
    $store = wbSyncStore($user);

    Http::fake([
        '*/api/advert/v3/adverts*' => Http::response([
            'adverts' => [
                [
                    'advertId' => 1234501,
                    'status' => 9,
                    'settings' => [
                        'paymentType' => 'cpc',
                        'name' => 'Поиск — новинки',
                        'placements' => ['search'],
                    ],
                    'nms' => [],
                    'timestamps' => [
                        'created' => '2027-01-01T09:00:00Z',
                        'updated' => '2027-01-09T09:00:00Z',
                        'started' => '2027-01-01T10:00:00Z',
                        'ended' => null,
                    ],
                    'currency' => 'RUB',
                ],
            ],
            'next' => '',
        ]),
        '*/api/advert/v2/budget' => Http::response([
            'adverts' => [
                ['advertId' => 1234501, 'currency' => 'RUB', 'total' => 120000],
            ],
        ]),
        '*/api/advert/v4/fullstats*' => Http::response([
            'rows' => [
                [
                    'advertId' => 1234501,
                    'nmId' => 200001,
                    'date' => '2027-01-09',
                    'placement' => 'search',
                    'conversionType' => 'direct',
                    'views' => 100,
                    'clicks' => 10,
                    'sum' => 20,
                    'orders' => 1,
                    'sumPrice' => 100,
                ],
                [
                    'advertId' => 1234501,
                    'nmId' => 200002,
                    'date' => '2027-01-09',
                    'placement' => 'recommendation',
                    'conversionType' => 'associated',
                    'views' => 50,
                    'clicks' => 5,
                    'sum' => 10,
                    'orders' => 2,
                    'sumPrice' => 200,
                ],
            ],
        ]),
    ]);

    $result = app(WbAdvertisingSyncService::class)->sync($store);
    $campaign = AdCampaign::query()->first();
    $stat = AdCampaignStat::query()->first();

    expect($result['records'])->toBe(2)
        ->and($campaign)->not->toBeNull()
        ->and($campaign->marketplace)->toBe('wildberries')
        ->and($campaign->external_campaign_id)->toBe('1234501')
        ->and($campaign->name)->toBe('Поиск — новинки')
        ->and($campaign->type)->toBe('search')
        ->and($campaign->raw_type)->toBe('search')
        ->and($campaign->payment_type)->toBe('cpc')
        ->and($campaign->status)->toBe('active')
        ->and($campaign->raw_status)->toBe('9')
        ->and((float) $campaign->budget)->toBe(120000.0)
        ->and($campaign->placement)->toBe('search')
        ->and($campaign->starts_at->toDateTimeString())->toBe('2027-01-01 10:00:00')
        ->and($campaign->ends_at)->toBeNull()
        ->and($campaign->synced_at)->not->toBeNull()
        ->and($campaign->raw_payload['advertId'])->toBe(1234501);

    expect($stat)->not->toBeNull()
        ->and($stat->campaign_id)->toBe($campaign->id)
        ->and($stat->marketplace)->toBe('wildberries')
        ->and($stat->date->toDateString())->toBe('2027-01-09')
        ->and($stat->impressions)->toBe(150)
        ->and($stat->clicks)->toBe(15)
        ->and((float) $stat->spend)->toBe(30.0)
        ->and($stat->orders)->toBe(3)
        ->and((float) $stat->revenue)->toBe(300.0)
        ->and((float) $stat->ctr)->toBe(10.0)
        ->and((float) $stat->cpc)->toBe(2.0)
        ->and((float) $stat->drr)->toBe(10.0);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/api/advert/v4/fullstats?')
        && str_contains($request->url(), 'advertIds=1234501')
        && str_contains($request->url(), 'beginDate=')
        && str_contains($request->url(), 'endDate='));
});

test('the WB review sync stores reviews, answers and comments', function () {
    wbSyncConfig();
    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00:00', 'UTC'));
    $user = User::factory()->create();
    $store = wbSyncStore($user);
    wbSyncProduct($store, '200001', 'WB-TEST-1', 'My WB Product', 800.0);

    $unanswered = [
        'id' => 'fb-1',
        'text' => 'Хороший товар',
        'productValuation' => 4,
        'createdDate' => '2027-01-08T10:00:00Z',
        'answer' => null,
        'orderStatus' => 'sold',
        'state' => 'wbRu',
        'productDetails' => [
            'nmId' => 200001,
            'productName' => 'My WB Product',
            'supplierArticle' => 'WB-TEST-1',
        ],
        'photoLinks' => [
            ['big' => 'https://wb.test/photo/1.jpg'],
            ['big' => 'https://wb.test/photo/2.jpg'],
        ],
        'video' => ['link' => '', 'previewImage' => '', 'durationSec' => 0],
        'userName' => 'Анна',
    ];
    $answered = array_merge($unanswered, [
        'id' => 'fb-2',
        'productValuation' => 5,
        'createdDate' => '2027-01-09T10:00:00Z',
        'answer' => ['text' => 'Спасибо за отзыв!', 'state' => 'wbRu', 'editable' => false],
        'photoLinks' => [],
        'video' => ['link' => 'https://wb.test/video/1.mp4', 'previewImage' => '', 'durationSec' => 5],
    ]);

    Http::fake(function (Request $request) use ($unanswered, $answered) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        $isAnswered = ($query['isAnswered'] ?? 'false') === 'true';

        return Http::response([
            'data' => [
                'countUnanswered' => 1,
                'countArchive' => 1,
                'feedbacks' => [$isAnswered ? $answered : $unanswered],
            ],
            'error' => false,
            'errorText' => '',
            'additionalErrors' => null,
        ]);
    });

    $result = app(WbReviewSyncService::class)->sync($store);
    $store->refresh();

    expect($result['records'])->toBe(2)
        ->and(MarketplaceReview::query()->count())->toBe(2)
        ->and($store->reviews_synced_at)->not->toBeNull()
        ->and($store->reviews_unavailable)->toBeFalse();

    $first = MarketplaceReview::query()->where('external_review_id', 'fb-1')->first();
    $second = MarketplaceReview::query()->where('external_review_id', 'fb-2')->first();

    expect($first)->not->toBeNull()
        ->and($first->marketplace)->toBe('wildberries')
        ->and($first->sku)->toBe('200001')
        ->and($first->product_name)->toBe('My WB Product')
        ->and($first->rating)->toBe(4)
        ->and($first->text)->toBe('Хороший товар')
        ->and($first->answered)->toBeFalse()
        ->and($first->answer_text)->toBeNull()
        ->and($first->photos_amount)->toBe(2)
        ->and($first->videos_amount)->toBe(0)
        ->and($first->comments_amount)->toBe(0)
        ->and($first->published_at->toDateTimeString())->toBe('2027-01-08 10:00:00')
        ->and($first->comments()->count())->toBe(0);

    expect($second)->not->toBeNull()
        ->and($second->answered)->toBeTrue()
        ->and($second->answer_text)->toBe('Спасибо за отзыв!')
        ->and($second->videos_amount)->toBe(1)
        ->and($second->comments_amount)->toBe(1);

    $comment = $second->comments()->first();

    expect($comment)->not->toBeNull()
        ->and($comment->external_comment_id)->toBe('fb-2:answer')
        ->and($comment->is_owner)->toBeTrue()
        ->and($comment->is_published)->toBeTrue()
        ->and($comment->text)->toBe('Спасибо за отзыв!');
});

test('a WB reviews 403 marks reviews unavailable without a sync error', function () {
    wbSyncConfig();
    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00:00', 'UTC'));
    $user = User::factory()->create();
    $store = wbSyncStore($user);
    $run = SyncRun::query()->create([
        'seller_id' => $store->id,
        'marketplace' => 'wildberries',
        'type' => 'reviews',
        'mode' => 'manual',
        'status' => SyncRun::STATUS_RUNNING,
        'records' => 0,
    ]);
    $recorder = new SyncRecorder($run);

    Http::fake([
        '*/api/v1/feedbacks*' => Http::response([
            'title' => 'Forbidden',
            'detail' => 'scope is not allowed for this resource',
            'code' => 'FORBIDDEN',
        ], 403),
    ]);

    $result = app(WbReviewSyncService::class)->sync($store, $recorder);

    expect($result['records'])->toBe(0)
        ->and($store->fresh()->reviews_unavailable)->toBeTrue()
        ->and($store->fresh()->reviews_unavailable_reason)->toBe('permission')
        ->and($store->fresh()->reviews_synced_at)->toBeNull()
        ->and($run->errors()->count())->toBe(0);
});

test('the WB prices, stocks, returns and ratings syncs populate the generic tables', function () {
    wbSyncConfig();
    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00:00', 'UTC'));
    $user = User::factory()->create();
    $store = wbSyncStore($user);
    $product = wbSyncProduct($store, '200001', 'WB-TEST-1', 'My WB Product', 0.0);
    $second = wbSyncProduct($store, '200002', 'WB-TEST-2', 'Second WB Product', 0.0);
    $order = Order::query()->create([
        'seller_id' => $store->id,
        'order_number' => '7000000000000000001.1.0',
        'marketplace' => 'wildberries',
        'status' => 'delivered',
        'total' => 800.0,
        'items_count' => 1,
        'ordered_at' => '2027-01-08 10:00:00',
    ]);

    Http::fake([
        '*/api/v2/list/goods/filter*' => Http::response([
            'data' => ['listGoods' => [wbSyncGood()]],
            'error' => false,
        ]),
        '*/api/analytics/v1/stocks-report/wb-warehouses' => Http::response([
            'data' => [
                'items' => [
                    [
                        'nmId' => 200001,
                        'chrtId' => 700001,
                        'warehouseId' => 500,
                        'warehouseName' => 'Склад WB',
                        'quantity' => 7,
                        'inWayToClient' => 2,
                        'inWayFromClient' => 1,
                    ],
                ],
            ],
        ]),
        '*/api/analytics/v1/stocks-report/seller-warehouses' => Http::response([
            'data' => [
                'items' => [
                    [
                        'nmId' => 200001,
                        'chrtId' => 700001,
                        'warehouseId' => 300,
                        'warehouseName' => 'Склад продавца',
                        'quantity' => 3,
                    ],
                    [
                        'nmId' => 200002,
                        'chrtId' => 700002,
                        'warehouseId' => 300,
                        'warehouseName' => 'Склад продавца',
                        'quantity' => 4,
                    ],
                ],
            ],
        ]),
        '*/api/v1/claims*' => function (Request $request) use ($order) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $archive = ($query['is_archive'] ?? 'false') === 'true';

            return Http::response([
                'claims' => [
                    [
                        'id' => $archive ? 'claim-2' : 'claim-1',
                        'user_comment' => 'Не подошёл товар',
                        'dt' => '2027-01-09T10:00:00Z',
                        'imt_name' => 'My WB Product',
                        'nm_id' => 200001,
                        'status' => $archive ? 2 : 0,
                        'price' => 800.0,
                        'currency_code' => '643',
                        'srid' => $order->order_number,
                    ],
                ],
            ]);
        },
        '*/api/analytics/v2/item-rating' => Http::response([
            'data' => [
                'sellerRating' => ['current' => 4.5],
                'feedbackIncrease' => ['current' => 1],
                'items' => [
                    [
                        'nmId' => 200001,
                        'rating' => 8.7,
                        'feedbackRating' => ['current' => 4.5],
                        'feedbackCount' => ['current' => 10],
                    ],
                ],
            ],
        ]),
    ]);

    app(WbPriceSyncService::class)->sync($store);
    app(WbStockSyncService::class)->sync($store);
    app(WbReturnSyncService::class)->sync($store);
    app(WbRatingSyncService::class)->sync($store);

    $product->refresh();
    $snapshot = ProductPriceSnapshot::query()->first();

    expect($snapshot)->not->toBeNull()
        ->and($snapshot->marketplace)->toBe('wildberries')
        ->and($snapshot->sku)->toBe('200001')
        ->and($snapshot->offer_id)->toBe('WB-TEST-1')
        ->and((float) $snapshot->price)->toBe(800.0)
        ->and((float) $snapshot->old_price)->toBe(1000.0)
        ->and((float) $snapshot->net_price)->toBe(760.0)
        ->and($snapshot->currency)->toBe('RUB')
        ->and($product->price_synced_at)->not->toBeNull();

    $fbo = ProductStockSnapshot::query()->where('scheme', 'fbo')->first();
    $fbs = ProductStockSnapshot::query()->where('scheme', 'fbs')
        ->where('external_product_id', '200001')->first();
    $other = ProductStockSnapshot::query()->where('scheme', 'fbs')
        ->where('external_product_id', '200002')->first();

    expect($fbo)->not->toBeNull()
        ->and($fbo->marketplace)->toBe('wildberries')
        ->and($fbo->warehouse_id)->toBe('500')
        ->and($fbo->warehouse_name)->toBe('Склад WB')
        ->and($fbo->present)->toBe(7)
        ->and($fbo->available)->toBe(7)
        ->and($fbo->in_transit)->toBe(3)
        ->and($fbo->is_current)->toBeTrue();

    expect($fbs)->not->toBeNull()
        ->and($fbs->warehouse_id)->toBe('300')
        ->and($fbs->present)->toBe(3)
        ->and($fbs->available)->toBe(3);

    expect($other)->not->toBeNull()
        ->and($other->available)->toBe(4);

    expect($product->fresh()->stock_fbo)->toBe(7)
        ->and($product->fresh()->stock_fbs)->toBe(3)
        ->and($product->fresh()->stock_available)->toBe(10)
        ->and($product->fresh()->in_transit)->toBe(3)
        ->and($product->fresh()->stock_synced_at)->not->toBeNull()
        ->and($second->fresh()->stock_available)->toBe(4);

    expect(MarketplaceReturn::query()->count())->toBe(2);

    $pending = MarketplaceReturn::query()->where('external_return_id', 'claim-1')->first();
    $approved = MarketplaceReturn::query()->where('external_return_id', 'claim-2')->first();

    expect($pending)->not->toBeNull()
        ->and($pending->marketplace)->toBe('wildberries')
        ->and($pending->order_id)->toBe($order->id)
        ->and($pending->posting_number)->toBe('7000000000000000001.1.0')
        ->and($pending->order_number)->toBe('7000000000000000001.1.0')
        ->and($pending->external_order_id)->toBe('7000000000000000001.1.0')
        ->and($pending->sku)->toBe('200001')
        ->and($pending->product_name)->toBe('My WB Product')
        ->and($pending->status)->toBe('pending')
        ->and($pending->status_label)->toBe('На рассмотрении')
        ->and($pending->reason)->toBe('Не подошёл товар')
        ->and((float) $pending->amount)->toBe(800.0)
        ->and($pending->currency)->toBe('RUB')
        ->and($pending->return_date->toDateTimeString())->toBe('2027-01-09 10:00:00');

    expect($approved)->not->toBeNull()
        ->and($approved->status)->toBe('approved')
        ->and($approved->status_label)->toBe('Одобрено');

    $rating = $product->fresh();

    expect($rating->content_rating)->toBe('87.00')
        ->and($rating->raw['rating']['feedbackRating']['current'])->toBe(4.5)
        ->and($rating->raw['nmID'])->toBe(200001);
});

test('the WB dispatcher and runner use the generic sync state tables', function () {
    wbSyncConfig();
    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00:00', 'UTC'));
    Queue::fake();
    wbSyncFakeCatalog();
    $user = User::factory()->create();
    $store = wbSyncStore($user);

    $run = app(WbSyncDispatcher::class)->dispatch($store, 'catalog', 'manual');

    expect($run)->not->toBeNull()
        ->and($run->marketplace)->toBe('wildberries')
        ->and($run->type)->toBe('catalog')
        ->and($run->mode)->toBe('manual')
        ->and($run->status)->toBe(SyncRun::STATUS_QUEUED);

    Queue::assertPushed(RunWbSync::class, fn (RunWbSync $job): bool => $job->syncRunId === $run->id);

    (new RunWbSync($run->id))->handle(app(WbSyncRunner::class));

    expect($run->fresh()->status)->toBe(SyncRun::STATUS_SUCCESS)
        ->and($run->fresh()->records)->toBe(1)
        ->and(Product::query()->where('marketplace', 'wildberries')->count())->toBe(1);

    $blockingRun = SyncRun::query()->create([
        'seller_id' => $store->id,
        'marketplace' => 'wildberries',
        'type' => 'prices',
        'mode' => 'manual',
        'status' => SyncRun::STATUS_RUNNING,
        'records' => 0,
    ]);

    expect(app(WbSyncDispatcher::class)->dispatch($store, 'catalog', 'manual'))->toBeNull();

    $blockingRun->forceFill(['status' => SyncRun::STATUS_FAILED, 'finished_at' => now()])->save();

    expect(fn () => app(WbSyncDispatcher::class)->dispatch($store, 'unknown-type', 'manual'))
        ->toThrow(WbApiException::class);
});

test('the WB scheduler dispatches one due type per store', function () {
    wbSyncConfig();
    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00:00', 'UTC'));
    Queue::fake();
    $user = User::factory()->create();
    $store = wbSyncStore($user);

    $dispatched = app(WbSyncScheduler::class)->dispatchDue();

    expect($dispatched)->toBe(1)
        ->and(SyncRun::query()->where('seller_id', $store->id)->count())->toBe(1)
        ->and(SyncRun::query()->where('seller_id', $store->id)->first()->type)->toBe('catalog')
        ->and(SyncRun::query()->where('seller_id', $store->id)->first()->marketplace)->toBe('wildberries')
        ->and(SyncRun::query()->where('seller_id', $store->id)->first()->mode)->toBe('initial');

    Queue::assertPushed(RunWbSync::class, 1);
});
