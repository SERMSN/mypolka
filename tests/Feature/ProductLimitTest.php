<?php

use App\Models\Product;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Subscriptions\ProductAccessService;
use App\Services\Subscriptions\SubscriptionService;
use Carbon\CarbonImmutable;

function productLimitStore(User $user, int $products, string $skuPrefix = 'SKU'): void
{
    $store = $user->stores()->create([
        'store_name' => 'Product Limit Store',
        'marketplace' => 'ozon',
        'data_source' => 'ozon',
    ]);

    for ($index = 1; $index <= $products; $index++) {
        Product::query()->create([
            'seller_id' => $store->id,
            'marketplace' => 'ozon',
            'external_product_id' => 'EXT-'.$index,
            'sku' => sprintf('%s-%03d', $skuPrefix, $index),
            'name' => sprintf('Product %03d', $index),
        ]);
    }
}

test('trial has no product limit while active plans honor their product cap', function () {
    $user = User::factory()->create();
    $subscriptions = app(SubscriptionService::class);
    $access = app(ProductAccessService::class);
    $start = SubscriptionPlan::query()->where('code', 'start')->firstOrFail();

    $subscriptions->startTrial($user);
    productLimitStore($user, 60);

    $trialAccess = $access->forUser($user);

    expect($trialAccess->limit)->toBeNull()
        ->and($trialAccess->hasLocked())->toBeFalse();

    $subscriptions->activate($user, $start, SubscriptionService::PERIOD_MONTHLY);
    $startAccess = $access->forUser($user);

    expect($startAccess->limit)->toBe(50)
        ->and($startAccess->totalProducts)->toBe(60)
        ->and($startAccess->allowedCount())->toBe(50)
        ->and($startAccess->lockedCount())->toBe(10)
        ->and($startAccess->hasLocked())->toBeTrue()
        ->and($startAccess->allows('ozon:SKU-001'))->toBeTrue()
        ->and($startAccess->allows('ozon:SKU-050'))->toBeTrue()
        ->and($startAccess->allows('ozon:SKU-051'))->toBeFalse();
});

test('an expired subscription exposes only the first two products by stable id', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', 'UTC'));

    $user = User::factory()->create();
    $subscriptions = app(SubscriptionService::class);
    $standard = SubscriptionPlan::query()->where('code', 'standard')->firstOrFail();

    productLimitStore($user, 3);
    $subscriptions->activate($user, $standard, SubscriptionService::PERIOD_MONTHLY);
    $this->travelTo(CarbonImmutable::parse('2027-01-20 10:00:00', 'UTC'));

    $access = app(ProductAccessService::class)->forUser($user);

    expect($access->expired)->toBeTrue()
        ->and($access->limit)->toBe(2)
        ->and($access->totalProducts)->toBe(3)
        ->and($access->allowedIds)->toBe(['ozon:SKU-001', 'ozon:SKU-002'])
        ->and($access->lockedCount())->toBe(1)
        ->and($access->allows('ozon:SKU-001'))->toBeTrue()
        ->and($access->allows('ozon:SKU-003'))->toBeFalse();
});

test('the products API returns only visible products and reports locked counts', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', 'UTC'));

    $user = User::factory()->create();
    productLimitStore($user, 3);
    $subscriptions = app(SubscriptionService::class);
    $standard = SubscriptionPlan::query()->where('code', 'standard')->firstOrFail();

    $subscriptions->activate($user, $standard, SubscriptionService::PERIOD_MONTHLY);
    createCabinetOrder($user, ['marketplace' => 'ozon'], [[
        'sku' => 'SKU-001',
        'product_name' => 'Product 001',
        'price' => 100,
    ]]);
    $this->travelTo(CarbonImmutable::parse('2027-01-20 10:00:00', 'UTC'));

    $response = $this->actingAs($user)
        ->getJson('/api/cabinet/products?period=month&per_page=100')
        ->assertOk();

    $names = collect($response->json('data'))->pluck('name')->all();

    expect($names)->toBe(['Product 001', 'Product 002'])
        ->and($response->json('meta.total'))->toBe(2)
        ->and($response->json('meta.allowed_count'))->toBe(2)
        ->and($response->json('meta.locked_count'))->toBe(1)
        ->and($response->json('meta.total_products'))->toBe(3);

    $this->actingAs($user)
        ->getJson('/api/cabinet/products?period=month&search=Product%20003')
        ->assertOk()
        ->assertJsonPath('meta.total', 0);
});

test('an expired account shows the payment banner and scopes dashboard orders', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', 'UTC'));

    $user = User::factory()->create();
    productLimitStore($user, 3);
    $subscriptions = app(SubscriptionService::class);
    $standard = SubscriptionPlan::query()->where('code', 'standard')->firstOrFail();
    $subscriptions->activate($user, $standard, SubscriptionService::PERIOD_MONTHLY);

    $this->travelTo(CarbonImmutable::parse('2027-01-20 10:00:00', 'UTC'));

    foreach (['SKU-001', 'SKU-002', 'SKU-003'] as $index => $sku) {
        createCabinetOrder($user, ['marketplace' => 'ozon'], [[
            'sku' => $sku,
            'product_name' => 'Product '.($index + 1),
            'price' => 100,
        ]]);
    }

    $this->actingAs($user)
        ->getJson('/api/cabinet/overview?period=month')
        ->assertOk()
        ->assertJsonPath('data.metrics.orders.raw', 2);

    $orders = $this->actingAs($user)
        ->getJson('/api/orders?period=month&per_page=100')
        ->assertOk()
        ->assertJsonPath('meta.total', 2);

    expect(collect($orders->json('data'))->pluck('product')->all())
        ->not->toContain('Product 3');

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertSee(__('mypolka.subscription.expired.title'));
});

test('an over-limit plan shows the product limit banner', function () {
    $user = User::factory()->create();
    productLimitStore($user, 60);
    $subscriptions = app(SubscriptionService::class);
    $start = SubscriptionPlan::query()->where('code', 'start')->firstOrFail();
    $subscriptions->activate($user, $start, SubscriptionService::PERIOD_MONTHLY);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertSee(__('mypolka.subscription.limit.title'));
});
