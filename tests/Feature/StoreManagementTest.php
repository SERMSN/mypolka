<?php

use App\Models\Seller;
use App\Models\User;

function makeStoreTestOrder(Seller $store, string $number, string $marketplace, string $product, string $sku): void
{
    $order = $store->orders()->create([
        'order_number' => $number,
        'customer_name' => 'Store Customer',
        'marketplace' => $marketplace,
        'status' => 'delivered',
        'total' => 1000,
        'items_count' => 1,
        'ordered_at' => now(),
    ]);

    $order->items()->create([
        'product_name' => $product,
        'sku' => $sku,
        'quantity' => 1,
        'price' => 1000,
    ]);
}

test('guests cannot access store management', function () {
    $this->get('/stores')->assertRedirect('/login');
    $this->get('/stores/create')->assertRedirect('/login');
    $this->post('/stores')->assertRedirect('/login');
});

test('marketplace connection fields follow marketplace requirements', function () {
    expect(config('marketplaces.wildberries.connection.client_id'))->toBeFalse()
        ->and(config('marketplaces.ozon.connection.client_id'))->toBeTrue()
        ->and(config('marketplaces.yandex_market.connection.client_id'))->toBeFalse();
});

test('the stores page lists the account stores and the active store', function () {
    $user = User::factory()->create();
    $ozon = $user->stores()->create(['store_name' => 'Ozon Store', 'marketplace' => 'ozon']);
    $wb = $user->stores()->create(['store_name' => 'WB Store', 'marketplace' => 'wildberries']);

    $this->actingAs($user)
        ->get('/stores')
        ->assertOk()
        ->assertSee('<title>Stores · myPolka</title>', false)
        ->assertSee('Ozon Store')
        ->assertSee('WB Store')
        ->assertSee('Wildberries')
        ->assertSee('Stores: 2')
        ->assertSee('Create store');
});

test('the store settings form exposes connection fields and no avatar choice', function () {
    $user = User::factory()->create();
    $store = $user->stores()->create(['store_name' => 'Ozon Store', 'marketplace' => 'ozon']);

    $this->actingAs($user)
        ->get(route('stores.edit', $store))
        ->assertOk()
        ->assertSee('API connection')
        ->assertSee('name="api_key"', false)
        ->assertSee('name="client_id"', false)
        ->assertDontSee('name="avatar"', false)
        ->assertDontSee('All marketplaces');
});

test('a store monthly goal can be configured and cleared', function () {
    $user = User::factory()->create();
    $store = $user->stores()->create(['store_name' => 'Ozon Store', 'marketplace' => 'ozon']);

    $this->actingAs($user)
        ->get(route('stores.edit', $store))
        ->assertOk()
        ->assertSee('name="monthly_goal"', false)
        ->assertSee(__('mypolka.stores.monthlyGoalHint'));

    $this->actingAs($user)
        ->patch(route('stores.update', $store), ['monthly_goal' => 125000])
        ->assertRedirect(route('stores.index'))
        ->assertSessionHas('status');

    expect($store->fresh()->monthly_goal)->toBe(125000);

    $this->actingAs($user)
        ->patch(route('stores.update', $store), ['monthly_goal' => ''])
        ->assertRedirect(route('stores.index'));

    expect($store->fresh()->monthly_goal)->toBeNull();
});

test('the store settings lock the marketplace and use the API company name', function () {
    $user = User::factory()->create();
    $store = $user->stores()->create([
        'store_name' => 'Old Store',
        'marketplace' => 'ozon',
        'data_source' => 'ozon',
        'ozon_company_name' => 'API Store',
    ]);

    $response = $this->actingAs($user)
        ->get(route('stores.edit', $store))
        ->assertOk()
        ->assertSee('value="API Store"', false)
        ->assertSee(__('mypolka.stores.identityLockedApi', ['marketplace' => $store->marketplaceLabel()]));

    expect($response->getContent())
        ->toMatch('/<input(?=[^>]*\bid="store_name")(?=[^>]*\bdisabled\b)[^>]*>/')
        ->toMatch('/<select(?=[^>]*\bid="marketplace")(?=[^>]*\bdisabled\b)[^>]*>/');
});

test('a user can create a store and it becomes active', function () {
    $user = User::factory()->create();
    $user->stores()->create(['store_name' => 'First Store']);

    $response = $this->actingAs($user)
        ->post(route('stores.store'), [
            'store_name' => 'New Store',
            'marketplace' => 'ozon',
            'api_key' => 'ozon-api-token',
            'client_id' => 'ozon-client-id',
        ])
        ->assertRedirect(route('stores.index'))
        ->assertSessionHas('status', __('mypolka.stores.created'));

    $store = $user->stores()->where('store_name', 'New Store')->first();

    expect($store)->not->toBeNull()
        ->and($store->marketplace)->toBe('ozon')
        ->and($store->api_key)->toBe('ozon-api-token')
        ->and($store->client_id)->toBe('ozon-client-id')
        ->and($user->stores()->count())->toBe(2)
        ->and($store->orders()->count())->toBe(0);

    $response->assertSessionHas('mypolka.active_store_id', $store->id);
});

test('switching the active store scopes cabinet APIs and orders', function () {
    $user = User::factory()->create();
    $ozon = $user->stores()->create(['store_name' => 'Ozon Store', 'marketplace' => 'ozon']);
    $wb = $user->stores()->create(['store_name' => 'WB Store', 'marketplace' => 'wildberries']);
    makeStoreTestOrder($ozon, 'OZON-ORDER', 'ozon', 'Ozon Product', 'OZON-1');
    makeStoreTestOrder($wb, 'WB-ORDER', 'wildberries', 'WB Product', 'WB-1');

    $this->actingAs($user)
        ->post(route('stores.activate', $ozon))
        ->assertRedirect(route('dashboard'));

    $this->getJson('/api/cabinet/products?period=month')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Ozon Product')
        ->assertJsonPath('state.marketplace', 'ozon');

    $this->getJson('/api/orders?period=month')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.number', 'OZON-ORDER')
        ->assertJsonPath('state.marketplace', 'ozon');

    $this->get('/products')
        ->assertOk()
        ->assertSee('aria-label="Marketplace"', false)
        ->assertSee("setMarketplace('ozon')", false)
        ->assertDontSee("setMarketplace('wildberries')", false)
        ->assertDontSee("setMarketplace('yandex_market')", false)
        ->assertDontSee("setMarketplace('all')", false);

    $this->actingAs($user)
        ->post(route('stores.activate', $wb))
        ->assertRedirect(route('dashboard'));

    $this->getJson('/api/cabinet/products?period=month')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'WB Product')
        ->assertJsonPath('state.marketplace', 'wildberries');

    $this->getJson('/api/orders?period=month')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.number', 'WB-ORDER')
        ->assertJsonPath('state.marketplace', 'wildberries');
});

test('all stores aggregate data and keep all marketplace filters available', function () {
    $user = User::factory()->create();
    $ozon = $user->stores()->create(['store_name' => 'Ozon Store', 'marketplace' => 'ozon']);
    $wb = $user->stores()->create(['store_name' => 'WB Store', 'marketplace' => 'wildberries']);
    makeStoreTestOrder($ozon, 'OZON-ORDER', 'ozon', 'Ozon Product', 'OZON-1');
    makeStoreTestOrder($wb, 'WB-ORDER', 'wildberries', 'WB Product', 'WB-1');

    $this->actingAs($user)
        ->post(route('stores.activate-all'))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('mypolka.active_store_id', 'all');

    $this->getJson('/api/orders?period=month')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('state.marketplace', null);

    $this->getJson('/api/orders?period=month&marketplace=ozon')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.number', 'OZON-ORDER');

    $this->getJson('/api/cabinet/overview?period=month')
        ->assertOk()
        ->assertJsonPath('data.metrics.orders.raw', 2)
        ->assertJsonCount(2, 'data.channels.segments');

    $this->getJson('/api/cabinet/products?period=month')
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Ozon Product');

    $this->getJson('/api/cabinet/stocks?period=month&warehouse=ozon')->assertOk();
    $this->getJson('/api/cabinet/finance?period=month&store=ozon-1')->assertOk();

    $this->get('/orders')
        ->assertOk()
        ->assertSee('aria-label="Marketplace"', false)
        ->assertSee('All stores')
        ->assertSee('Ozon')
        ->assertSee('Wildberries')
        ->assertSee("setMarketplace('all')", false)
        ->assertSee("setMarketplace('ozon')", false)
        ->assertSee("setMarketplace('wildberries')", false)
        ->assertSee("setMarketplace('yandex_market')", false);
});

test('store creation is blocked when the account limit is reached', function () {
    $user = User::factory()->create(['store_limit' => 1]);
    $user->stores()->create(['store_name' => 'Only Store', 'marketplace' => 'wildberries']);

    $this->actingAs($user)
        ->get('/stores')
        ->assertOk()
        ->assertSee('Stores: 1 of 1')
        ->assertSee('Store limit reached for the current plan.');

    $this->actingAs($user)
        ->get('/stores/create')
        ->assertRedirect(route('stores.index'))
        ->assertSessionHas('error', __('mypolka.stores.limitReached'));

    $this->actingAs($user)
        ->post(route('stores.store'), [
            'store_name' => 'Blocked Store',
            'marketplace' => 'ozon',
        ])
        ->assertRedirect(route('stores.index'))
        ->assertSessionHas('error', __('mypolka.stores.limitReached'));

    expect($user->stores()->count())->toBe(1);
});

test('a user cannot manage another account store', function () {
    $owner = User::factory()->create();
    $store = $owner->stores()->create(['store_name' => 'Owner Store', 'marketplace' => 'ozon']);
    $other = User::factory()->create();
    $other->stores()->create(['store_name' => 'Other Store', 'marketplace' => 'wildberries']);

    $this->actingAs($other)->get(route('stores.edit', $store))->assertNotFound();
    $this->actingAs($other)->post(route('stores.activate', $store))->assertNotFound();
    $this->actingAs($other)->delete(route('stores.destroy', $store))->assertNotFound();

    expect($store->fresh())->not->toBeNull();
});

test('store creation validates its name and marketplace', function (array $payload, string $field) {
    $user = User::factory()->create();
    $user->stores()->create(['store_name' => 'Existing Store', 'marketplace' => 'wildberries']);

    $this->actingAs($user)
        ->post(route('stores.store'), $payload)
        ->assertSessionHasErrors($field);
})->with([
    'missing name' => [['marketplace' => 'ozon'], 'store_name'],
    'missing marketplace' => [['store_name' => 'New Store'], 'marketplace'],
    'unknown marketplace' => [['store_name' => 'New Store', 'marketplace' => 'amazon'], 'marketplace'],
]);

test('store identity stays locked while connection settings can be updated', function () {
    $user = User::factory()->create();
    $store = $user->stores()->create([
        'store_name' => 'Old Store',
        'marketplace' => 'ozon',
        'data_source' => 'ozon',
        'ozon_company_name' => 'API Store',
    ]);

    $this->actingAs($user)
        ->patch(route('stores.update', $store), [
            'api_key' => 'ozon-api-token',
            'client_id' => 'ozon-client',
        ])
        ->assertRedirect(route('stores.index'))
        ->assertSessionHas('status', __('mypolka.stores.updated'));

    $store->refresh();

    expect($store->store_name)->toBe('API Store')
        ->and($store->marketplace)->toBe('ozon')
        ->and($store->api_key)->toBe('ozon-api-token')
        ->and($store->client_id)->toBe('ozon-client');

    $this->actingAs($user)
        ->patch(route('stores.update', $store), [
            'store_name' => 'Renamed Again',
            'marketplace' => 'wildberries',
        ])
        ->assertSessionHasNoErrors();

    expect($store->fresh()->store_name)->toBe('API Store')
        ->and($store->fresh()->marketplace)->toBe('ozon')
        ->and($store->fresh()->api_key)->toBe('ozon-api-token')
        ->and($store->fresh()->client_id)->toBe('ozon-client');
});

test('the last store cannot be deleted but another store can be removed', function () {
    $user = User::factory()->create();
    $first = $user->stores()->create(['store_name' => 'First Store', 'marketplace' => 'ozon']);
    $second = $user->stores()->create(['store_name' => 'Second Store', 'marketplace' => 'wildberries']);

    $this->actingAs($user)
        ->delete(route('stores.destroy', $first))
        ->assertRedirect(route('stores.index'))
        ->assertSessionHas('status', __('mypolka.stores.deleted'));

    expect($user->stores()->whereKey($first->id)->exists())->toBeFalse()
        ->and($user->stores()->count())->toBe(1);

    $this->actingAs($user)
        ->delete(route('stores.destroy', $second))
        ->assertRedirect(route('stores.index'))
        ->assertSessionHas('error', __('mypolka.stores.cannotDeleteLast'));

    expect($user->stores()->whereKey($second->id)->exists())->toBeTrue();
});
