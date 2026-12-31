<?php

use App\Models\MarketplaceReview;
use App\Models\User;
use App\Services\Cabinet\CabinetReadCache;
use App\Services\Cabinet\ProductCostService;
use Carbon\CarbonImmutable;

test('the overview response is cached and invalidated for a store', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = User::factory()->create();
    $store = $user->seller()->create(['store_name' => 'Cache Store']);

    createCabinetOrder($user, [
        'total' => 1000,
        'items_count' => 1,
    ]);

    $first = $this->actingAs($user)
        ->getJson('/api/cabinet/overview?period=month')
        ->assertOk()
        ->json('data.metrics.revenue.raw');

    expect($first)->toEqual(1000);

    // Bypass the application mutation paths to prove the response is served
    // from the persistent read cache.
    createCabinetOrder($user, [
        'total' => 500,
        'items_count' => 1,
    ]);

    $cached = $this->actingAs($user)
        ->getJson('/api/cabinet/overview?period=month')
        ->assertOk()
        ->json('data.metrics.revenue.raw');

    expect($cached)->toEqual(1000);

    app(CabinetReadCache::class)->invalidateSeller($store);

    $fresh = $this->actingAs($user)
        ->getJson('/api/cabinet/overview?period=month')
        ->assertOk()
        ->json('data.metrics.revenue.raw');

    expect($fresh)->toEqual(1500);
});

test('the overview core and widgets sections are cached separately and share analytics', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = User::factory()->create();
    $store = $user->seller()->create(['store_name' => 'Split Cache Store']);

    createCabinetOrder($user, [
        'total' => 1000,
        'items_count' => 1,
    ], [
        ['product_name' => 'Nordic Mug', 'sku' => 'MUG-350', 'quantity' => 1, 'price' => 1000],
    ]);

    $core = $this->actingAs($user)
        ->getJson('/api/cabinet/overview?period=month&section=core')
        ->assertOk()
        ->assertJsonPath('data.metrics.revenue.raw', 1000)
        ->assertJsonPath('data.revenue_chart.has_data', true);

    expect($core->json('data.attention'))->toBeNull()
        ->and($core->json('data.top_products'))->toBeNull();

    $widgets = $this->actingAs($user)
        ->getJson('/api/cabinet/overview?period=month&section=widgets')
        ->assertOk()
        ->assertJsonStructure(['data' => ['attention', 'channels', 'ads', 'stocks', 'abc', 'top_products', 'revenue_structure', 'stores']]);

    expect($widgets->json('data.metrics'))->toBeNull();
});

test('a product cost change invalidates the cached overview', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = User::factory()->create();
    $store = $user->seller()->create(['store_name' => 'Cost Cache Store']);

    createCabinetOrder($user, [
        'total' => 1000,
        'items_count' => 1,
    ], [
        ['product_name' => 'Nordic Mug', 'sku' => 'MUG-350', 'quantity' => 1, 'price' => 1000],
    ]);

    $before = $this->actingAs($user)
        ->getJson('/api/cabinet/overview?period=month')
        ->assertOk()
        ->json('data.metrics.net_profit.raw');

    app(ProductCostService::class)->setCost($store, 'MUG-350', 900);

    $after = $this->actingAs($user)
        ->getJson('/api/cabinet/overview?period=month')
        ->assertOk()
        ->json('data.metrics.net_profit.raw');

    expect($after)->toBeLessThan($before);
});

test('Ozon counters are cached and invalidated for a store', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = User::factory()->create();
    $store = $user->stores()->create([
        'store_name' => 'Counter Cache Store',
        'marketplace' => 'ozon',
        'data_source' => 'ozon',
    ]);

    MarketplaceReview::query()->create([
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'external_review_id' => 'review-1',
        'sku' => 'MUG-350',
        'product_name' => 'Nordic Mug',
        'rating' => 5,
        'answered' => false,
        'published_at' => now()->subDay(),
    ]);

    $first = $this->actingAs($user)
        ->getJson('/api/cabinet/counters?period=month')
        ->assertOk()
        ->json('data.reviews');

    expect($first)->toBe(1);

    MarketplaceReview::query()->create([
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'external_review_id' => 'review-2',
        'sku' => 'MUG-350',
        'product_name' => 'Nordic Mug',
        'rating' => 5,
        'answered' => false,
        'published_at' => now()->subDay(),
    ]);

    $cached = $this->actingAs($user)
        ->getJson('/api/cabinet/counters?period=month')
        ->assertOk()
        ->json('data.reviews');

    expect($cached)->toBe(1);

    app(CabinetReadCache::class)->invalidateStore($store->id);

    $fresh = $this->actingAs($user)
        ->getJson('/api/cabinet/counters?period=month')
        ->assertOk()
        ->json('data.reviews');

    expect($fresh)->toBe(2);
});
