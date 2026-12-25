<?php

use App\Jobs\RunOzonSync;
use App\Models\FinanceAccrual;
use App\Models\FinanceAccrualType;
use App\Models\FinanceBalance;
use App\Models\MarketplaceReturn;
use App\Models\Order;
use App\Models\Product;
use App\Models\Seller;
use App\Models\SyncError;
use App\Models\SyncRun;
use App\Models\User;
use App\Services\Ozon\OzonFinanceSyncService;
use App\Services\Ozon\OzonOrderSyncService;
use App\Services\Ozon\OzonReturnSyncService;
use App\Services\Ozon\OzonSyncDispatcher;
use App\Services\Ozon\OzonSyncRunner;
use App\Services\Sync\SyncRecorder;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

function stage42Store(User $user, array $overrides = []): Seller
{
    return $user->stores()->create(array_merge([
        'store_name' => 'Stage 42 Ozon',
        'marketplace' => 'ozon',
        'data_source' => 'ozon',
        'client_id' => '1000001',
        'api_key' => 'mock-ozon-api-key',
        'connection_status' => 'connected',
    ], $overrides));
}

function stage42Product(
    Seller $store,
    string $sku,
    string $offerId,
    string $name,
    float $price,
    array $overrides = [],
): Product {
    return Product::query()->create(array_merge([
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'external_product_id' => $offerId,
        'offer_id' => $offerId,
        'sku' => $sku,
        'name' => $name,
        'price' => $price,
        'stock_available' => 0,
        'status' => 'active',
        'is_present' => true,
    ], $overrides));
}

function stage42PostingFbsDelivered(): array
{
    return [
        'posting_number' => '1000001-000107-1',
        'order_number' => '1000001-000107',
        'order_id' => 700107,
        'status' => 'delivered',
        'substatus' => 'posting_transferring_to_delivery',
        'delivery_schema' => 'FBS',
        'in_process_at' => '2026-12-23T03:43:29Z',
        'products' => [[
            'sku' => 500010,
            'offer_id' => 'PHN-CSE',
            'name' => 'Phone Case',
            'quantity' => 1,
            'price' => ['amount' => '1290.0', 'currency' => 'RUB'],
        ]],
        'financial_data' => [
            'products' => [[
                'product_id' => 500010,
                'price' => 1290.0,
                'quantity' => 1,
                'commission' => ['amount' => 193.5, 'percent' => 15],
                'payout' => 1096.5,
                'customer_price' => ['amount' => '1290.0', 'currency' => 'RUB'],
            ]],
        ],
        'analytics_data' => [
            'warehouse_id' => 201,
            'warehouse_name' => 'Склад продавца (FBS)',
        ],
        'delivery_method' => [
            'name' => 'Доставка Ozon',
            'warehouse' => 'Склад продавца (FBS)',
            'warehouse_id' => 201,
        ],
        'customer' => ['name' => 'Елена Соколова'],
    ];
}

function stage42PostingFbsCancelled(): array
{
    return array_merge(stage42PostingFbsDelivered(), [
        'posting_number' => '1000001-000108-1',
        'order_number' => '1000001-000108',
        'order_id' => 700108,
        'status' => 'cancelled',
        'substatus' => 'posting_canceled',
        'in_process_at' => '2026-12-22T03:43:29Z',
        'products' => [[
            'sku' => 500010,
            'offer_id' => 'PHN-CSE',
            'name' => 'Phone Case',
            'quantity' => 1,
            'price' => ['amount' => '500.0', 'currency' => 'RUB'],
        ]],
        'financial_data' => [
            'products' => [[
                'product_id' => 500010,
                'price' => 500.0,
                'quantity' => 1,
                'commission' => ['amount' => 75.0, 'percent' => 15],
                'payout' => 425.0,
                'customer_price' => ['amount' => '500.0', 'currency' => 'RUB'],
            ]],
        ],
        'customer' => ['name' => 'Иван Орлов'],
    ]);
}

function stage42PostingFbo(): array
{
    return [
        'posting_number' => '1000001-000221-1',
        'order_number' => '1000001-000221',
        'order_id' => 700221,
        'status' => 'delivering',
        'substatus' => 'posting_in_carriage',
        'delivery_schema' => 'FBO',
        'in_process_at' => '2026-12-20T00:24:29Z',
        'created_at' => '2026-12-19T23:30:29Z',
        'products' => [[
            'sku' => 500001,
            'offer_id' => 'AUD-PRO',
            'name' => 'Wireless Earbuds Pro',
            'quantity' => 1,
            'price' => ['amount' => '5490.0', 'currency' => 'RUB'],
        ]],
        'financial_data' => [
            'products' => [[
                'product_id' => 500001,
                'price' => 5490.0,
                'quantity' => 1,
                'commission' => ['amount' => 823.5, 'percent' => 15],
                'payout' => 4666.5,
            ]],
        ],
        'analytics_data' => [
            'warehouse_id' => 102,
            'warehouse_name' => 'Хоругвино (FBO)',
        ],
        'delivery_method' => [
            'name' => 'Доставка Ozon',
            'warehouse' => 'Хоругвино (FBO)',
            'warehouse_id' => 102,
        ],
    ];
}

function fakeStage42Orders(array $fbs, array $fbo): void
{
    Http::fake(function (Request $request) use ($fbs, $fbo) {
        $path = parse_url($request->url(), PHP_URL_PATH);

        return match ($path) {
            '/v4/posting/fbs/list' => Http::response([
                'cursor' => '',
                'has_next' => false,
                'postings' => $fbs,
            ]),
            '/v3/posting/fbo/list' => Http::response([
                'cursor' => '',
                'has_next' => false,
                'postings' => $fbo,
            ]),
            default => Http::response(['message' => 'Unexpected Ozon endpoint: '.$path], 500),
        };
    });
}

function stage42OrderForReturn(Seller $store, string $postingNumber, string $status = 'delivered'): Order
{
    return Order::query()->create([
        'seller_id' => $store->id,
        'order_number' => $postingNumber,
        'customer_name' => 'Return Customer',
        'marketplace' => 'ozon',
        'status' => $status,
        'total' => 1000,
        'items_count' => 1,
        'ordered_at' => CarbonImmutable::parse('2026-07-20 10:00:00', 'UTC'),
    ]);
}

function stage42ReturnFbsPartial(): array
{
    return [
        'id' => 910003,
        'order_id' => 700164,
        'order_number' => '1000001-000164',
        'posting_number' => '1000001-000164-1',
        'schema' => 'FBS',
        'type' => 'PartialReturn',
        'return_reason_name' => 'Повреждена упаковка',
        'product' => [
            'sku' => 500001,
            'offer_id' => 'AUD-PRO',
            'name' => 'Wireless Earbuds Pro',
            'price' => ['currency_code' => 'RUB', 'price' => 5490.0],
            'price_without_commission' => ['currency_code' => 'RUB', 'price' => 4666.5],
            'commission_percent' => 15,
            'commission' => ['currency_code' => 'RUB', 'price' => 823.5],
            'quantity' => 1,
        ],
        'logistic' => [
            'return_date' => '2026-07-23T05:31:29Z',
            'technical_return_moment' => '2026-07-24T05:31:29Z',
            'final_moment' => '2026-07-26T05:31:29Z',
        ],
        'visual' => [
            'status' => [
                'id' => 3,
                'display_name' => 'В пункте выдачи',
                'sys_name' => 'ArrivedAtReturnPlace',
            ],
            'change_moment' => '2026-07-24T05:31:29Z',
        ],
        'storage' => [
            'sum' => ['currency_code' => 'RUB', 'price' => 0],
            'tariffication_start_date' => '2026-07-25T05:31:29Z',
            'days' => 2,
            'utilization_sum' => ['currency_code' => 'RUB', 'price' => 0],
        ],
        'place' => ['id' => 101, 'name' => 'Хоругвино (FBO)'],
        'target_place' => ['id' => 201, 'name' => 'Склад продавца (FBS)'],
        'compensation_status' => [
            'status' => [
                'id' => 1,
                'display_name' => 'Отправлена на компенсацию',
                'sys_name' => 'Sent',
            ],
            'change_moment' => '2026-07-25T05:31:29Z',
        ],
    ];
}

function stage42ReturnFboFull(): array
{
    $return = stage42ReturnFbsPartial();
    $return['id'] = 910001;
    $return['order_id'] = 700223;
    $return['order_number'] = '1000001-000223';
    $return['posting_number'] = '1000001-000223-1';
    $return['schema'] = 'FBO';
    $return['type'] = 'FullReturn';
    $return['return_reason_name'] = 'Не подошёл размер';
    $return['product'] = [
        'sku' => 500002,
        'offer_id' => 'MUG-350',
        'name' => 'Ceramic Mug 350 ml',
        'price' => ['currency_code' => 'RUB', 'price' => 990.0],
        'price_without_commission' => ['currency_code' => 'RUB', 'price' => 841.5],
        'commission_percent' => 15,
        'commission' => ['currency_code' => 'RUB', 'price' => 148.5],
        'quantity' => 1,
    ];

    return $return;
}

function stage42ReturnMissing(): array
{
    $return = stage42ReturnFbsPartial();
    $return['id'] = 910999;
    $return['order_id'] = 700999;
    $return['order_number'] = '1000001-000999';
    $return['posting_number'] = '1000001-000999-1';

    return $return;
}

function fakeStage42Returns(array $returns): void
{
    Http::fake(function (Request $request) use ($returns) {
        $path = parse_url($request->url(), PHP_URL_PATH);

        return match ($path) {
            '/v1/returns/list' => Http::response([
                'returns' => $returns,
                'has_next' => false,
            ]),
            default => Http::response(['message' => 'Unexpected Ozon endpoint: '.$path], 500),
        };
    });
}

function stage42FinanceTypes(): array
{
    return [
        ['id' => 1, 'name' => 'Продажа', 'description' => 'Начисление за проданный товар'],
        ['id' => 2, 'name' => 'Комиссия за продажу', 'description' => 'Комиссия Ozon'],
        ['id' => 3, 'name' => 'Логистика', 'description' => 'Доставка'],
        ['id' => 4, 'name' => 'Хранение', 'description' => 'Хранение'],
        ['id' => 5, 'name' => 'Возврат', 'description' => 'Возврат'],
        ['id' => 6, 'name' => 'Штраф', 'description' => 'Штраф'],
        ['id' => 7, 'name' => 'Выплата', 'description' => 'Выплата'],
        ['id' => 8, 'name' => 'Корректировка', 'description' => 'Корректировка'],
        ['id' => 9, 'name' => 'Эквайринг', 'description' => 'Эквайринг'],
        ['id' => 10, 'name' => 'Прочие услуги', 'description' => 'Прочие услуги'],
    ];
}

function stage42PostingGroup(string $date): array
{
    return [
        'accrual_id' => 100691,
        'date' => $date,
        'unit_number' => '1000001-000107-1',
        'accrued_category' => 'POSTING',
        'total_amount' => ['amount' => '984.25', 'currency' => 'RUB'],
        'posting' => [
            'delivery_schema' => 'FBS',
            'products' => [[
                'sku' => 500010,
                'commission' => ['amount' => '-193.50', 'currency' => 'RUB'],
                'delivery' => ['amount' => '-80.00', 'currency' => 'RUB'],
            ]],
        ],
        'item_fees' => [
            'fees' => [[
                'sku' => 500010,
                'fees' => [
                    ['accrued' => ['amount' => '-12.90', 'currency' => 'RUB'], 'type_id' => 4],
                    ['accrued' => ['amount' => '-19.35', 'currency' => 'RUB'], 'type_id' => 9],
                ],
            ]],
        ],
    ];
}

function stage42NonItemGroup(string $date): array
{
    return [
        'accrual_id' => 200001,
        'date' => $date,
        'unit_number' => '',
        'accrued_category' => 'NON_ITEM',
        'total_amount' => ['amount' => '-100.00', 'currency' => 'RUB'],
        'non_item_fee' => [
            'accrued' => ['amount' => '-100.00', 'currency' => 'RUB'],
            'type_id' => 7,
        ],
    ];
}

function stage42PostingAccruals(string $date): array
{
    $rows = [
        [1, '1290.00', '1290.00'],
        [2, '-193.50', null],
        [3, '-80.00', null],
        [4, '-12.90', null],
        [9, '-19.35', null],
    ];

    return [
        'posting_number' => '1000001-000107-1',
        'accruals' => array_map(static fn (array $row): array => [
            'accrual_date' => $date,
            'accrued' => ['amount' => $row[1], 'currency' => 'RUB'],
            'quantity' => 1,
            'seller_price' => $row[2] !== null
                ? ['amount' => $row[2], 'currency' => 'RUB']
                : null,
            'sku' => 500010,
            'type_id' => $row[0],
        ], $rows),
    ];
}

function stage42Balance(): array
{
    return [
        'cashflows' => [
            'sales' => [
                'amount' => ['currency_code' => 'RUB', 'value' => 1290.0],
                'fee' => ['currency_code' => 'RUB', 'value' => 193.5],
            ],
        ],
        'total' => [
            'opening_balance' => ['currency_code' => 'RUB', 'value' => 0],
            'closing_balance' => ['currency_code' => 'RUB', 'value' => 884.25],
            'accrued' => ['currency_code' => 'RUB', 'value' => 884.25],
            'payments' => [
                ['currency_code' => 'RUB', 'value' => 100.0],
            ],
        ],
    ];
}

function fakeStage42Finance(
    array $daily,
    array $types,
    array $postingAccruals,
    array $balance,
    ?int &$typesCalls = null,
): void {
    $typesResponse = static function () use ($types, &$typesCalls) {
        if ($typesCalls !== null) {
            $typesCalls++;
        }

        return Http::response(['accrual_types' => $types]);
    };

    Http::fake(function (Request $request) use ($daily, $postingAccruals, $balance, $typesResponse) {
        $path = parse_url($request->url(), PHP_URL_PATH);
        $data = $request->data();

        return match ($path) {
            '/v1/finance/accrual/types' => $typesResponse(),
            '/v1/finance/accrual/by-day' => Http::response([
                'accruals' => $daily[$data['date'] ?? ''] ?? [],
                'last_id' => '',
            ]),
            '/v1/finance/accrual/postings' => Http::response([
                'posting_accruals' => $postingAccruals,
            ]),
            '/v1/finance/balance' => Http::response($balance),
            default => Http::response(['message' => 'Unexpected Ozon endpoint: '.$path], 500),
        };
    });
}

test('the Ozon orders sync maps FBS/FBO postings and the order APIs show them', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC'));
    Queue::fake();

    $user = User::factory()->create();
    $store = stage42Store($user);
    stage42Product($store, '500010', 'PHN-CSE', 'Phone Case', 1290.0);
    stage42Product($store, '500001', 'AUD-PRO', 'Wireless Earbuds Pro', 5490.0);

    fakeStage42Orders(
        [stage42PostingFbsDelivered(), stage42PostingFbsCancelled()],
        [stage42PostingFbo()],
    );

    $run = app(OzonSyncDispatcher::class)->dispatch($store, 'orders', 'initial');

    expect($run)->not->toBeNull();

    (new RunOzonSync($run->id))->handle(app(OzonSyncRunner::class));

    expect($run->fresh()->status)->toBe(SyncRun::STATUS_SUCCESS)
        ->and(Order::query()->count())->toBe(3)
        ->and(Order::query()->where('seller_id', $store->id)->count())->toBe(3);

    $fbs = Order::query()->where('order_number', '1000001-000107-1')->first();
    $cancelled = Order::query()->where('order_number', '1000001-000108-1')->first();
    $fbo = Order::query()->where('order_number', '1000001-000221-1')->first();

    expect($fbs)->not->toBeNull()
        ->and($fbs->external_order_number)->toBe('1000001-000107')
        ->and($fbs->external_order_id)->toBe('700107')
        ->and($fbs->scheme)->toBe('fbs')
        ->and($fbs->status)->toBe('delivered')
        ->and($fbs->raw_status)->toBe('delivered')
        ->and($fbs->substatus)->toBe('posting_transferring_to_delivery')
        ->and($fbs->customer_name)->toBe('Елена Соколова')
        ->and((float) $fbs->total)->toBe(1290.0)
        ->and($fbs->items_count)->toBe(1)
        ->and($fbs->ordered_at->toDateTimeString())->toBe('2026-12-23 03:43:29')
        ->and($fbs->warehouse)->toBe('Склад продавца (FBS)')
        ->and($fbs->financial_data)->toBeArray();

    $fbsItem = $fbs->items()->first();

    expect($fbsItem->sku)->toBe('500010')
        ->and($fbsItem->offer_id)->toBe('PHN-CSE')
        ->and($fbsItem->product_name)->toBe('Phone Case')
        ->and((float) $fbsItem->price)->toBe(1290.0)
        ->and((float) $fbsItem->customer_price)->toBe(1290.0)
        ->and((float) $fbsItem->commission)->toBe(193.5)
        ->and((float) $fbsItem->payout)->toBe(1096.5);

    expect($cancelled)->not->toBeNull()
        ->and($cancelled->status)->toBe('cancelled');

    expect($fbo)->not->toBeNull()
        ->and($fbo->scheme)->toBe('fbo')
        ->and($fbo->status)->toBe('shipped')
        ->and($fbo->customer_name)->toBeNull()
        ->and((float) $fbo->total)->toBe(5490.0);

    $secondRun = app(OzonSyncDispatcher::class)->dispatch($store, 'orders', 'manual');

    expect($secondRun)->not->toBeNull();

    (new RunOzonSync($secondRun->id))->handle(app(OzonSyncRunner::class));

    expect($secondRun->fresh()->status)->toBe(SyncRun::STATUS_SUCCESS)
        ->and(Order::query()->count())->toBe(3)
        ->and($fbs->fresh()->items()->count())->toBe(1);

    $orders = $this->actingAs($user)
        ->getJson('/api/orders?period=month')
        ->assertOk()
        ->assertJsonCount(3, 'data');

    expect(collect($orders->json('data'))->pluck('number')->all())->toContain(
        '1000001-000107-1',
        '1000001-000108-1',
        '1000001-000221-1',
    );

    $fboRow = collect($orders->json('data'))->firstWhere('number', '1000001-000221-1');

    expect($fboRow['customer'])->toBe('—')
        ->and($fboRow['external_number'])->toBe('1000001-000221');

    $insights = $this->actingAs($user)
        ->getJson('/api/orders/insights?period=month')
        ->assertOk();

    expect($insights->json('data.cards.0.value'))->toBe(Format::number(3))
        ->and($insights->json('data.cards.1.value'))->toBe(Format::currency(6780))
        ->and($insights->json('data.cards.2.value'))->toBe(Format::currency(3390))
        ->and($insights->json('data.cards.3.value'))->toBe(Format::number(1));
});

test('the Ozon order sync feeds Dashboard and Unit Economics with real postings', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC'));

    $user = User::factory()->create();
    $store = stage42Store($user);
    stage42Product($store, '500010', 'PHN-CSE', 'Phone Case', 1290.0);
    stage42Product($store, '500001', 'AUD-PRO', 'Wireless Earbuds Pro', 5490.0);

    fakeStage42Orders(
        [stage42PostingFbsDelivered(), stage42PostingFbsCancelled()],
        [stage42PostingFbo()],
    );

    app(OzonOrderSyncService::class)->sync($store);

    $overview = $this->actingAs($user)
        ->getJson('/api/cabinet/overview?period=month')
        ->assertOk();

    expect($overview->json('data.metrics.orders.value'))->toBe(Format::number(2))
        ->and($overview->json('data.metrics.revenue.value'))->toBe(Format::currency(6780))
        ->and($overview->json('data.metrics.average.value'))->toBe(Format::currency(3390));

    $unit = $this->actingAs($user)
        ->getJson('/api/cabinet/unit-economics/insights?period=month')
        ->assertOk();

    expect($unit->json('data.cards.0.value'))->toBe(Format::currency(6780))
        ->and($unit->json('data.products'))->toBe(2)
        ->and($unit->json('data.units'))->toBe(2);
});

test('the Ozon returns sync links postings and marks full returns', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC'));

    $user = User::factory()->create();
    $store = stage42Store($user);
    $partialOrder = stage42OrderForReturn($store, '1000001-000164-1');
    $fullOrder = stage42OrderForReturn($store, '1000001-000223-1');
    $run = SyncRun::query()->create([
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'type' => 'returns',
        'mode' => 'manual',
        'status' => SyncRun::STATUS_RUNNING,
        'records' => 0,
    ]);
    $recorder = new SyncRecorder($run);

    fakeStage42Returns([
        stage42ReturnFbsPartial(),
        stage42ReturnFboFull(),
        stage42ReturnMissing(),
    ]);

    $result = app(OzonReturnSyncService::class)->sync($store, $recorder);
    $recorder->complete($result['records']);

    expect($result['records'])->toBe(3)
        ->and(MarketplaceReturn::query()->count())->toBe(3)
        ->and(SyncError::query()->count())->toBe(1)
        ->and($run->fresh()->status)->toBe(SyncRun::STATUS_PARTIAL);

    $partial = MarketplaceReturn::query()->where('external_return_id', '910003')->first();
    $full = MarketplaceReturn::query()->where('external_return_id', '910001')->first();
    $missing = MarketplaceReturn::query()->where('external_return_id', '910999')->first();

    expect($partial)->not->toBeNull()
        ->and($partial->order_id)->toBe($partialOrder->id)
        ->and($partial->scheme)->toBe('fbs')
        ->and($partial->type)->toBe('PartialReturn')
        ->and($partial->reason)->toBe('Повреждена упаковка')
        ->and($partial->status)->toBe('ArrivedAtReturnPlace')
        ->and($partial->product_name)->toBe('Wireless Earbuds Pro')
        ->and($partial->sku)->toBe('500001')
        ->and($partial->offer_id)->toBe('AUD-PRO')
        ->and((float) $partial->amount)->toBe(5490.0)
        ->and((float) $partial->commission_amount)->toBe(823.5)
        ->and($partial->storage_days)->toBe(2)
        ->and($partial->compensation_status)->toBe('Отправлена на компенсацию')
        ->and($partial->raw_payload)->toBeArray();

    expect($full)->not->toBeNull()
        ->and($full->order_id)->toBe($fullOrder->id)
        ->and($full->scheme)->toBe('fbo')
        ->and($full->type)->toBe('FullReturn')
        ->and((float) $full->amount)->toBe(990.0)
        ->and($fullOrder->fresh()->status)->toBe('returned')
        ->and($partialOrder->fresh()->status)->toBe('delivered');

    expect($missing)->not->toBeNull()
        ->and($missing->order_id)->toBeNull()
        ->and($missing->posting_number)->toBe('1000001-000999-1');
});

test('the Ozon finance sync stores accruals, types, balance and exposes the Finance ledger', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC'));
    config(['ozon.sync.rate_limit.enabled' => false]);

    $user = User::factory()->create();
    $store = stage42Store($user, ['store_name' => 'Finance Ozon']);
    stage42Product($store, '500010', 'PHN-CSE', 'Phone Case', 1290.0);
    $date = CarbonImmutable::now()->subDay()->toDateString();
    $typesCalls = 0;

    fakeStage42Finance(
        [$date => [stage42PostingGroup($date), stage42NonItemGroup($date)]],
        stage42FinanceTypes(),
        [stage42PostingAccruals($date)],
        stage42Balance(),
        $typesCalls,
    );

    $service = app(OzonFinanceSyncService::class);
    $result = $service->sync($store);

    expect($result['records'])->toBe(6)
        ->and($typesCalls)->toBe(1)
        ->and(FinanceAccrualType::query()->count())->toBe(10)
        ->and(FinanceAccrual::query()->count())->toBe(6)
        ->and(FinanceBalance::query()->count())->toBe(1);

    $sale = FinanceAccrual::query()->where('type_id', 1)->first();
    $acquiring = FinanceAccrual::query()->where('type_id', 9)->first();
    $payout = FinanceAccrual::query()->where('type_id', 7)->first();

    expect($sale)->not->toBeNull()
        ->and($sale->accrual_id)->toBe('100691')
        ->and($sale->posting_number)->toBe('1000001-000107-1')
        ->and($sale->type_name)->toBe('Продажа')
        ->and($sale->product_name)->toBe('Phone Case')
        ->and((float) $sale->amount)->toBe(1290.0)
        ->and((float) $sale->seller_price)->toBe(1290.0)
        ->and($sale->category)->toBe('POSTING');

    expect($acquiring)->not->toBeNull()
        ->and((float) $acquiring->amount)->toBe(-19.35)
        ->and($acquiring->type_name)->toBe('Эквайринг');

    expect($payout)->not->toBeNull()
        ->and((float) $payout->amount)->toBe(-100.0)
        ->and($payout->category)->toBe('NON_ITEM')
        ->and($payout->posting_number)->toBeNull();

    $balance = FinanceBalance::query()->first();

    expect((float) $balance->closing_balance)->toBe(884.25)
        ->and((float) $balance->payments_total)->toBe(100.0);

    $service->sync($store);

    expect($typesCalls)->toBe(1)
        ->and(FinanceAccrual::query()->count())->toBe(6)
        ->and(FinanceBalance::query()->count())->toBe(1);

    $ledger = $this->actingAs($user)
        ->getJson('/api/cabinet/finance?period=month&per_page=500')
        ->assertOk()
        ->assertJsonPath('meta.total', 6);

    $ledgerTypes = collect($ledger->json('data'))->pluck('type.key');

    expect($ledgerTypes)->toContain('sale', 'commission', 'logistics', 'storage', 'acquiring', 'payout');

    $acquiringRow = collect($ledger->json('data'))->firstWhere('type.key', 'acquiring');

    expect($acquiringRow['description'])->toBe('Acquiring and payment processing');

    $this->actingAs($user)
        ->getJson('/api/cabinet/finance?period=month&store=ozon-'.$store->id)
        ->assertOk()
        ->assertJsonPath('meta.total', 6);

    $insights = $this->actingAs($user)
        ->getJson('/api/cabinet/finance/insights?period=month')
        ->assertOk();

    expect($insights->json('data.cards.0.value'))->toBe(Format::currency(1290))
        ->and($insights->json('data.cards.1.value'))->toBe(Format::currency(405.75))
        ->and($insights->json('data.cards.2.value'))->toBe(Format::currency(100))
        ->and($insights->json('data.cards.3.value'))->toBe(Format::number(6))
        ->and(collect($insights->json('data.donut.segments'))->pluck('key'))->toContain('acquiring')
        ->and($insights->json('data.details.title'))->toBe('Top operations')
        ->and($insights->json('data.details.items'))->toHaveCount(5);
});

test('the Ozon scheduler dispatches orders, returns and finance', function () {
    Queue::fake();

    $user = User::factory()->create();
    $store = stage42Store($user);

    foreach (['catalog', 'prices', 'stocks'] as $type) {
        SyncRun::query()->create([
            'seller_id' => $store->id,
            'marketplace' => 'ozon',
            'type' => $type,
            'mode' => 'initial',
            'status' => SyncRun::STATUS_SUCCESS,
            'records' => 1,
        ]);
    }

    $this->artisan('ozon:sync-dispatch')->assertSuccessful();
    $orders = SyncRun::query()->where('seller_id', $store->id)->where('type', 'orders')->first();

    expect($orders)->not->toBeNull()
        ->and($orders->status)->toBe(SyncRun::STATUS_QUEUED);

    $orders->forceFill([
        'status' => SyncRun::STATUS_SUCCESS,
        'finished_at' => now(),
    ])->save();

    $this->artisan('ozon:sync-dispatch')->assertSuccessful();
    $returns = SyncRun::query()->where('seller_id', $store->id)->where('type', 'returns')->first();

    expect($returns)->not->toBeNull();

    $returns->forceFill([
        'status' => SyncRun::STATUS_SUCCESS,
        'finished_at' => now(),
    ])->save();

    $this->artisan('ozon:sync-dispatch')->assertSuccessful();
    $finance = SyncRun::query()->where('seller_id', $store->id)->where('type', 'finance')->first();

    expect($finance)->not->toBeNull();
});
