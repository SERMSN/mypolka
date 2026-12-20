<?php

use App\Models\Order;
use App\Models\User;
use App\Support\Format;
use Carbon\CarbonImmutable;

function makeApiTestOrder(User $user, array $overrides = []): Order
{
    static $sequence = 0;
    $sequence++;

    $seller = $user->seller()->firstOrCreate(['user_id' => $user->id], ['store_name' => 'API Store']);

    return $seller->orders()->create(array_merge([
        'order_number' => sprintf('API-%04d', $sequence),
        'customer_name' => 'Test Customer',
        'marketplace' => 'wildberries',
        'status' => 'delivered',
        'total' => 1000,
        'items_count' => 1,
        'ordered_at' => now(),
    ], $overrides));
}

function addApiTestItems(Order $order, int $count): void
{
    for ($i = 1; $i <= $count; $i++) {
        $order->items()->create([
            'product_name' => 'Product '.$i,
            'sku' => 'SKU-'.$order->id.'-'.$i,
            'quantity' => 1,
            'price' => 100,
        ]);
    }

    $order->forceFill(['items_count' => $count])->save();
}

test('guests cannot access the orders API', function () {
    $this->getJson('/api/orders')->assertUnauthorized();
});

test('the orders API returns only the current seller orders with default sorting and pagination', function () {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Mine Store']);

    $orders = collect(range(1, 12))->map(fn ($i) => makeApiTestOrder($user, [
        'order_number' => sprintf('A-%02d', $i),
        'ordered_at' => now()->subDays(12 - $i),
    ]));

    /** @var Order $newest */
    $newest = $orders->firstWhere('order_number', 'A-12');
    $newest->forceFill(['items_count' => 2])->save();
    addApiTestItems($newest, 2);

    $otherUser = User::factory()->create();
    makeApiTestOrder($otherUser, ['order_number' => 'OTHER-1', 'marketplace' => 'ozon']);

    $response = $this->actingAs($user)->getJson('/api/orders');

    $response->assertOk()
        ->assertJsonCount(10, 'data')
        ->assertJsonPath('meta.per_page', 10)
        ->assertJsonPath('meta.total', 12)
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonPath('meta.pages', [1, 2])
        ->assertJsonPath('meta.has_previous', false)
        ->assertJsonPath('meta.has_next', true)
        ->assertJsonPath('meta.summary', 'Showing 1–10 (total 12)')
        ->assertJsonPath('state.sort', 'date')
        ->assertJsonPath('state.dir', 'desc')
        ->assertJsonPath('state.page', 1)
        ->assertJsonPath('state.per_page', 10)
        ->assertJsonPath('state.status', null)
        ->assertJsonPath('state.marketplace', null)
        ->assertJsonPath('data.0.number', 'A-12')
        ->assertJsonPath('data.0.customer', 'Test Customer')
        ->assertJsonPath('data.0.product', 'Product 1')
        ->assertJsonPath('data.0.more', '+1 more')
        ->assertJsonPath('data.0.items_count', '2')
        ->assertJsonPath('data.0.total', Format::currency(1000))
        ->assertJsonPath('data.0.marketplace.key', 'wildberries')
        ->assertJsonPath('data.0.marketplace.label', 'Wildberries')
        ->assertJsonPath('data.0.marketplace.dot_class', 'bg-marketplace-wildberries')
        ->assertJsonPath('data.0.status.key', 'delivered')
        ->assertJsonPath('data.0.status.label', 'Delivered')
        ->assertJsonStructure([
            'data' => [[
                'id', 'number', 'customer', 'date',
                'marketplace' => ['key', 'label', 'dot_class'],
                'product', 'more', 'items_count', 'total',
                'status' => ['key', 'label', 'badge_class'],
            ]],
            'meta' => [
                'current_page', 'last_page', 'per_page', 'total', 'from', 'to',
                'summary', 'pages', 'has_previous', 'has_next',
            ],
            'state' => ['sort', 'dir', 'page', 'per_page', 'status', 'marketplace', 'url'],
        ]);

    expect(collect($response->json('data'))->pluck('number'))->not->toContain('OTHER-1');
});

test('the orders API preserves every allowed sort column in both directions', function () {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Sort Store']);

    makeApiTestOrder($user, [
        'order_number' => 'MP-1',
        'ordered_at' => now()->subDays(5),
        'marketplace' => 'wildberries',
        'total' => 100,
        'status' => 'returned',
    ]);
    makeApiTestOrder($user, [
        'order_number' => 'MP-2',
        'ordered_at' => now()->subDays(4),
        'marketplace' => 'ozon',
        'total' => 200,
        'status' => 'cancelled',
    ]);
    makeApiTestOrder($user, [
        'order_number' => 'MP-3',
        'ordered_at' => now()->subDays(3),
        'marketplace' => 'yandex_market',
        'total' => 300,
        'status' => 'delivered',
    ]);
    makeApiTestOrder($user, [
        'order_number' => 'MP-4',
        'ordered_at' => now()->subDays(2),
        'marketplace' => 'wildberries',
        'total' => 400,
        'status' => 'shipped',
    ]);
    makeApiTestOrder($user, [
        'order_number' => 'MP-5',
        'ordered_at' => now()->subDays(1),
        'marketplace' => 'ozon',
        'total' => 500,
        'status' => 'processing',
    ]);

    $this->actingAs($user);

    $numbers = function (array $query): array {
        return collect($this->getJson('/api/orders?'.http_build_query($query))->assertOk()->json('data'))
            ->pluck('number')
            ->all();
    };

    expect($numbers(['sort' => 'date', 'dir' => 'asc']))->toBe(['MP-1', 'MP-2', 'MP-3', 'MP-4', 'MP-5']);
    expect($numbers(['sort' => 'date', 'dir' => 'desc']))->toBe(['MP-5', 'MP-4', 'MP-3', 'MP-2', 'MP-1']);

    expect($numbers(['sort' => 'number', 'dir' => 'asc']))->toBe(['MP-1', 'MP-2', 'MP-3', 'MP-4', 'MP-5']);
    expect($numbers(['sort' => 'number', 'dir' => 'desc']))->toBe(['MP-5', 'MP-4', 'MP-3', 'MP-2', 'MP-1']);

    expect($numbers(['sort' => 'total', 'dir' => 'asc']))->toBe(['MP-1', 'MP-2', 'MP-3', 'MP-4', 'MP-5']);
    expect($numbers(['sort' => 'total', 'dir' => 'desc']))->toBe(['MP-5', 'MP-4', 'MP-3', 'MP-2', 'MP-1']);

    expect($numbers(['sort' => 'status', 'dir' => 'asc']))->toBe(['MP-2', 'MP-3', 'MP-5', 'MP-1', 'MP-4']);
    expect($numbers(['sort' => 'status', 'dir' => 'desc']))->toBe(['MP-4', 'MP-1', 'MP-5', 'MP-3', 'MP-2']);

    expect($numbers(['sort' => 'marketplace', 'dir' => 'asc']))->toBe(['MP-5', 'MP-2', 'MP-4', 'MP-1', 'MP-3']);
    expect($numbers(['sort' => 'marketplace', 'dir' => 'desc']))->toBe(['MP-3', 'MP-4', 'MP-1', 'MP-5', 'MP-2']);
});

test('status and marketplace filters combine with sorting and pagination', function () {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Filter Store']);

    foreach (range(1, 20) as $i) {
        makeApiTestOrder($user, [
            'order_number' => sprintf('F-%02d', $i),
            'marketplace' => 'ozon',
            'status' => 'delivered',
            'total' => $i * 100,
        ]);
    }

    makeApiTestOrder($user, ['order_number' => 'G-1', 'marketplace' => 'ozon', 'status' => 'shipped', 'total' => 9999]);
    makeApiTestOrder($user, ['order_number' => 'G-2', 'marketplace' => 'ozon', 'status' => 'shipped', 'total' => 9999]);
    makeApiTestOrder($user, ['order_number' => 'H-1', 'marketplace' => 'wildberries', 'status' => 'delivered', 'total' => 9999]);
    makeApiTestOrder($user, ['order_number' => 'H-2', 'marketplace' => 'wildberries', 'status' => 'delivered', 'total' => 9999]);
    makeApiTestOrder($user, ['order_number' => 'I-1', 'marketplace' => 'ozon', 'status' => 'cancelled', 'total' => 9999]);

    $this->actingAs($user);

    $response = $this->getJson('/api/orders?'.http_build_query([
        'status' => 'delivered',
        'marketplace' => 'ozon',
        'sort' => 'total',
        'dir' => 'desc',
        'page' => 2,
    ]));

    $response->assertOk()
        ->assertJsonCount(10, 'data')
        ->assertJsonPath('meta.total', 20)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonPath('meta.current_page', 2)
        ->assertJsonPath('state.status', 'delivered')
        ->assertJsonPath('state.marketplace', 'ozon')
        ->assertJsonPath('state.sort', 'total')
        ->assertJsonPath('state.dir', 'desc')
        ->assertJsonPath('state.page', 2)
        ->assertJsonPath('state.per_page', 10)
        ->assertJsonPath('data.0.number', 'F-10')
        ->assertJsonPath('data.0.total', Format::currency(1000))
        ->assertJsonPath('data.9.number', 'F-01');

    $rows = collect($response->json('data'));

    expect($rows->every(fn (array $row) => $row['status']['key'] === 'delivered'))->toBeTrue();
    expect($rows->every(fn (array $row) => $row['marketplace']['key'] === 'ozon'))->toBeTrue();

    // A bookmarked page past the end is clamped to the last real page.
    $this->getJson('/api/orders?'.http_build_query([
        'status' => 'delivered',
        'marketplace' => 'ozon',
        'sort' => 'total',
        'dir' => 'desc',
        'page' => 99,
    ]))->assertOk()
        ->assertJsonPath('meta.current_page', 2)
        ->assertJsonPath('state.page', 2)
        ->assertJsonPath('data.0.number', 'F-10');
});

test('the orders API supports search by order, customer and product', function () {
    $user = User::factory()->create();
    $seller = $user->seller()->create(['store_name' => 'Search Store']);

    $one = makeApiTestOrder($user, [
        'order_number' => 'SEARCH-001',
        'customer_name' => 'Alice Johnson',
    ]);
    $one->items()->create([
        'product_name' => 'Ceramic Mug',
        'sku' => 'MUG-350',
        'quantity' => 1,
        'price' => 100,
    ]);
    $one->forceFill(['items_count' => 1])->save();

    $two = makeApiTestOrder($user, [
        'order_number' => 'SEARCH-002',
        'customer_name' => 'Bob Smith',
    ]);
    $two->items()->create([
        'product_name' => 'Studio Headphones',
        'sku' => 'AUD-PRO',
        'quantity' => 1,
        'price' => 100,
    ]);
    $two->forceFill(['items_count' => 1])->save();

    $other = User::factory()->create();
    $other->seller()->create(['store_name' => 'Other Search Store']);
    $otherOrder = $other->seller->orders()->create([
        'order_number' => 'SEARCH-OTHER',
        'customer_name' => 'Alice Johnson',
        'marketplace' => 'ozon',
        'status' => 'delivered',
        'total' => 100,
        'items_count' => 1,
        'ordered_at' => now(),
    ]);
    $otherOrder->items()->create([
        'product_name' => 'Ceramic Mug',
        'sku' => 'MUG-OTHER',
        'quantity' => 1,
        'price' => 100,
    ]);

    $this->actingAs($user);

    foreach (['SEARCH-001', 'Alice Johnson', 'Ceramic Mug', 'MUG-350'] as $search) {
        $this->getJson('/api/orders?'.http_build_query(['search' => $search]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.number', 'SEARCH-001')
            ->assertJsonPath('state.search', $search);
    }

    $this->getJson('/api/orders?'.http_build_query(['search' => 'no-such-order']))
        ->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('meta.total', 0);

    expect($seller->orders()->count())->toBe(2);
});

test('the orders API rejects values outside the whitelists', function (array $query, string $field) {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Validation Store']);

    $this->actingAs($user)
        ->getJson('/api/orders?'.http_build_query($query))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'unknown sort' => [['sort' => 'not-a-column'], 'sort'],
    'SQL injection attempt in sort' => [['sort' => 'total; drop table orders'], 'sort'],
    'unknown direction' => [['dir' => 'sideways'], 'dir'],
    'unknown status' => [['status' => 'new'], 'status'],
    'unknown marketplace' => [['marketplace' => 'amazon'], 'marketplace'],
    'unknown period' => [['period' => '30d'], 'period'],
    'zero page' => [['page' => 0], 'page'],
    'non-numeric page' => [['page' => 'first'], 'page'],
    'unsupported per page' => [['per_page' => 8], 'per_page'],
    'zero per page' => [['per_page' => 0], 'per_page'],
    'non-numeric per page' => [['per_page' => 'all'], 'per_page'],
    'oversized search' => [['search' => str_repeat('a', 101)], 'search'],
]);

test('the orders API supports every configured page size', function (int $perPage) {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Page Size Store']);
    makeApiTestOrder($user, ['order_number' => 'P-1']);

    $this->actingAs($user)
        ->getJson('/api/orders?'.http_build_query(['per_page' => $perPage]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.per_page', $perPage)
        ->assertJsonPath('state.per_page', $perPage);
})->with(\App\Models\Order::PER_PAGE_OPTIONS);

test('the orders API localizes labels with the selected locale', function () {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Язык Store']);

    makeApiTestOrder($user, [
        'order_number' => 'RU-1',
        'marketplace' => 'yandex_market',
        'status' => 'delivered',
    ]);

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->getJson('/api/orders')
        ->assertOk()
        ->assertJsonPath('data.0.status.label', 'Доставлен')
        ->assertJsonPath('data.0.marketplace.label', 'Яндекс Маркет')
        ->assertJsonPath('meta.summary', 'Показано 1–1 (всего 1)');
});

test('the orders API applies the selected period and marketplace', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Period Store']);

    makeApiTestOrder($user, [
        'order_number' => 'CUR-OZON',
        'marketplace' => 'ozon',
        'ordered_at' => CarbonImmutable::parse('2026-06-10 10:00:00', 'UTC'),
    ]);
    makeApiTestOrder($user, [
        'order_number' => 'CUR-WB',
        'marketplace' => 'wildberries',
        'ordered_at' => CarbonImmutable::parse('2026-06-11 10:00:00', 'UTC'),
    ]);
    makeApiTestOrder($user, [
        'order_number' => 'PREV-OZON',
        'marketplace' => 'ozon',
        'ordered_at' => CarbonImmutable::parse('2026-05-20 10:00:00', 'UTC'),
    ]);

    $this->actingAs($user)
        ->getJson('/api/orders?'.http_build_query([
            'marketplace' => 'ozon',
            'period' => 'month',
        ]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.number', 'CUR-OZON')
        ->assertJsonPath('state.period', 'month')
        ->assertJsonPath('state.marketplace', 'ozon');
});
