<?php

use App\Models\SyncRun;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

function fakeOzonConnection(array $overrides = []): void
{
    Http::fake(array_merge([
        '*/v1/roles' => Http::response([
            'expires_at' => '2027-12-31T23:59:59Z',
            'roles' => [
                ['name' => 'Seller API', 'methods' => ['/v1/roles', '/v1/seller/info', '/v3/product/list']],
            ],
        ]),
        '*/v1/seller/info' => Http::response([
            'company' => [
                'name' => 'Nordic Home Mock',
                'legal_name' => 'Nordic Home Mock LLC',
                'currency' => 'RUB',
                'inn' => '123456789012',
                'tax_system' => 'USN',
            ],
            'subscription' => [
                'is_premium' => true,
                'type' => 'PREMIUM_PRO',
            ],
        ]),
        '*/api/client/token' => Http::response([
            'access_token' => 'mock-performance-token',
            'expires_in' => 1800,
            'token_type' => 'Bearer',
        ]),
        '*/api/client/campaign*' => Http::response([
            'list' => [
                ['id' => 'campaign-1', 'title' => 'Mock campaign'],
            ],
        ]),
    ], $overrides));
}

function connectedOzonStore(User $user, array $overrides = []): App\Models\Seller
{
    return $user->stores()->create(array_merge([
        'store_name' => 'Ozon Store',
        'marketplace' => 'ozon',
        'data_source' => 'ozon',
        'client_id' => '1000001',
        'api_key' => 'mock-ozon-api-key',
    ], $overrides));
}

test('an Ozon store connection is checked and connection metadata is stored', function () {
    fakeOzonConnection();
    $user = User::factory()->create();
    $store = connectedOzonStore($user);

    $this->actingAs($user)
        ->post(route('stores.check', $store))
        ->assertRedirect(route('stores.index'))
        ->assertSessionHas('status', __('mypolka.stores.connection.success'));

    $store->refresh();

    expect($store->connection_status)->toBe('connected')
        ->and($store->connection_error)->toBeNull()
        ->and($store->connection_checked_at)->not->toBeNull()
        ->and($store->store_name)->toBe('Nordic Home Mock')
        ->and($store->ozon_company_name)->toBe('Nordic Home Mock')
        ->and($store->currency_code)->toBe('RUB')
        ->and($store->subscription_type)->toBe('PREMIUM_PRO')
        ->and($store->api_key_expires_at)->not->toBeNull();

    Http::assertSentCount(2);
    Http::assertSent(fn (Illuminate\Http\Client\Request $request): bool => $request->url() === 'http://mock-ozon:8090/v1/roles'
        && $request->hasHeader('Client-Id', '1000001')
        && $request->hasHeader('Api-Key', 'mock-ozon-api-key'));
    Http::assertSent(fn (Illuminate\Http\Client\Request $request): bool => $request->url() === 'http://mock-ozon:8090/v1/seller/info');
});

test('a connection check without credentials is rejected and explained', function () {
    Http::fake();
    $user = User::factory()->create();
    $store = connectedOzonStore($user, ['client_id' => null, 'api_key' => null]);

    $this->actingAs($user)
        ->post(route('stores.check', $store))
        ->assertRedirect(route('stores.index'))
        ->assertSessionHas('error', __('mypolka.stores.connection.missingCredentials'));

    expect($store->fresh()->connection_status)->toBe('error')
        ->and($store->fresh()->connection_error)->toBe(__('mypolka.stores.connection.missingCredentials'));

    Http::assertNothingSent();
});

test('an Ozon API error marks the store connection as failed', function () {
    Http::fake([
        '*/v1/roles' => Http::response(['message' => 'Invalid API key'], 401),
    ]);
    $user = User::factory()->create();
    $store = connectedOzonStore($user);

    $this->actingAs($user)
        ->post(route('stores.check', $store))
        ->assertRedirect(route('stores.index'))
        ->assertSessionHas('error', __('mypolka.stores.connection.failed'));

    expect($store->fresh()->connection_status)->toBe('error')
        ->and($store->fresh()->connection_error)->toContain('Invalid API key');
});

test('the store form never renders a saved API key or performance secret', function () {
    $user = User::factory()->create();
    $store = connectedOzonStore($user, [
        'api_key' => 'super-secret-ozon-key',
        'performance_client_id' => 'performance-client',
        'performance_client_secret' => 'super-secret-performance',
    ]);

    $this->actingAs($user)
        ->get(route('stores.edit', $store))
        ->assertOk()
        ->assertSee('name="api_key"', false)
        ->assertSee('type="password"', false)
        ->assertSee('name="performance_client_id"', false)
        ->assertSee('name="performance_client_secret"', false)
        ->assertDontSee('super-secret-ozon-key')
        ->assertDontSee('super-secret-performance');
});

test('a new Ozon store receives Ozon data source and Performance credentials', function () {
    fakeOzonConnection();
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('stores.store'), [
            'store_name' => 'Connected Ozon Store',
            'marketplace' => 'ozon',
            'client_id' => '1000001',
            'api_key' => 'mock-ozon-api-key',
            'performance_client_id' => 'performance-client',
            'performance_client_secret' => 'performance-secret',
            'check' => '1',
        ])
        ->assertRedirect(route('stores.index'))
        ->assertSessionHas('status', __('mypolka.stores.connection.success'));

    $store = $user->stores()->first();

    expect($store)->not->toBeNull()
        ->and($store->store_name)->toBe('Nordic Home Mock')
        ->and($store->data_source)->toBe('ozon')
        ->and($store->connection_status)->toBe('connected')
        ->and($store->performance_client_id)->toBe('performance-client')
        ->and($store->performance_client_secret)->toBe('performance-secret');

    expect(DB::table('sellers')->where('id', $store->id)->value('performance_client_secret'))
        ->not->toBe('performance-secret');

    Http::assertSentCount(4);
});

test('a new non-Ozon store uses an empty data source and does not send credentials to Ozon', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('stores.store'), [
            'store_name' => 'WB Store',
            'marketplace' => 'wildberries',
            'api_key' => 'wb-token',
        ])
        ->assertRedirect(route('stores.index'));

    $store = $user->stores()->where('store_name', 'WB Store')->first();

    expect($store->data_source)->toBe('none')
        ->and($store->connection_status)->toBe('unchecked');
});

test('changed Ozon credentials reset the stored connection status', function () {
    fakeOzonConnection();
    $user = User::factory()->create();
    $store = connectedOzonStore($user);

    $this->actingAs($user)->post(route('stores.check', $store))->assertSessionHas('status');
    expect($store->fresh()->connection_status)->toBe('connected');

    $this->actingAs($user)
        ->patch(route('stores.update', $store), [
            'store_name' => $store->store_name,
            'marketplace' => 'ozon',
            'client_id' => $store->client_id,
            'api_key' => 'a-new-ozon-key',
        ])
        ->assertRedirect(route('stores.index'));

    expect($store->fresh()->connection_status)->toBe('unchecked')
        ->and($store->fresh()->connection_error)->toBeNull()
        ->and($store->fresh()->api_key)->toBe('a-new-ozon-key');
});

test('connection check is only available for Ozon source stores and owners', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $wb = $owner->stores()->create([
        'store_name' => 'WB Store',
        'marketplace' => 'wildberries',
        'data_source' => 'none',
    ]);
    $ozon = connectedOzonStore($owner);

    $this->actingAs($owner)
        ->post(route('stores.check', $wb))
        ->assertRedirect(route('stores.index'))
        ->assertSessionHas('error', __('mypolka.stores.connection.unsupported'));

    $this->actingAs($other)
        ->post(route('stores.check', $ozon))
        ->assertNotFound();
});

test('an Ozon connection check validates Performance credentials and the token', function () {
    fakeOzonConnection();
    $user = User::factory()->create();
    $store = connectedOzonStore($user, [
        'performance_client_id' => 'mock-performance@advertising.performance.ozon.ru',
        'performance_client_secret' => 'mock-performance-secret',
    ]);

    $this->actingAs($user)
        ->post(route('stores.check', $store))
        ->assertRedirect(route('stores.index'))
        ->assertSessionHas('status', __('mypolka.stores.connection.success'));

    $store->refresh();

    expect($store->connection_status)->toBe('connected')
        ->and($store->performance_connection_status)->toBe('connected')
        ->and($store->performance_connection_error)->toBeNull()
        ->and($store->performance_checked_at)->not->toBeNull();

    Http::assertSentCount(4);
    Http::assertSent(fn (Request $request): bool => $request->url() === 'http://mock-ozon:8090/api/client/token'
        && $request->method() === 'POST'
        && $request->data() === [
            'client_id' => 'mock-performance@advertising.performance.ozon.ru',
            'client_secret' => 'mock-performance-secret',
            'grant_type' => 'client_credentials',
        ]);
    Http::assertSent(fn (Request $request): bool => $request->url() === 'http://mock-ozon:8090/api/client/campaign'
        && $request->hasHeader('Authorization', 'Bearer mock-performance-token'));
});

test('a Performance API failure is stored separately from the Seller API connection', function () {
    fakeOzonConnection([
        '*/api/client/token' => Http::response(['error' => 'invalid_client'], 401),
    ]);
    $user = User::factory()->create();
    $store = connectedOzonStore($user, [
        'performance_client_id' => 'wrong-client',
        'performance_client_secret' => 'wrong-secret',
    ]);

    $this->actingAs($user)
        ->post(route('stores.check', $store))
        ->assertRedirect(route('stores.index'))
        ->assertSessionHas('status', __('mypolka.stores.connection.success'));

    $store->refresh();

    expect($store->connection_status)->toBe('connected')
        ->and($store->performance_connection_status)->toBe('error')
        ->and($store->performance_connection_error)->toBe('invalid_client')
        ->and($store->performance_checked_at)->not->toBeNull();

    Http::assertSentCount(3);
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/api/client/campaign'));
});

test('the Performance token is cached between connection checks', function () {
    fakeOzonConnection();
    $user = User::factory()->create();
    $store = connectedOzonStore($user, [
        'performance_client_id' => 'mock-performance@advertising.performance.ozon.ru',
        'performance_client_secret' => 'mock-performance-secret',
    ]);

    $this->actingAs($user)->post(route('stores.check', $store))->assertSessionHas('status');
    $this->actingAs($user)->post(route('stores.check', $store))->assertSessionHas('status');

    Http::assertSentCount(7);
});

test('a connection check without Performance credentials does not request a Performance token', function () {
    fakeOzonConnection();
    $user = User::factory()->create();
    $store = connectedOzonStore($user);

    $this->actingAs($user)
        ->post(route('stores.check', $store))
        ->assertSessionHas('status', __('mypolka.stores.connection.success'));

    $store->refresh();

    expect($store->performance_connection_status)->toBe('unchecked')
        ->and($store->performance_connection_error)->toBeNull()
        ->and($store->performance_checked_at)->toBeNull();

    Http::assertSentCount(2);
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/api/client/token'));
});

test('changing Performance credentials resets their connection state', function () {
    fakeOzonConnection();
    $user = User::factory()->create();
    $store = connectedOzonStore($user, [
        'performance_client_id' => 'old-client',
        'performance_client_secret' => 'old-secret',
    ]);

    $this->actingAs($user)->post(route('stores.check', $store))->assertSessionHas('status');
    expect($store->fresh()->performance_connection_status)->toBe('connected');

    $this->actingAs($user)
        ->patch(route('stores.update', $store), [
            'store_name' => $store->store_name,
            'marketplace' => 'ozon',
            'client_id' => $store->client_id,
            'performance_client_id' => 'new-client',
            'performance_client_secret' => 'new-secret',
        ])
        ->assertRedirect(route('stores.index'));

    $store->refresh();

    expect($store->performance_client_id)->toBe('new-client')
        ->and($store->performance_connection_status)->toBe('unchecked')
        ->and($store->performance_connection_error)->toBeNull()
        ->and($store->performance_checked_at)->toBeNull();
});

test('the stores page shows the latest sync run and performance status', function () {
    $user = User::factory()->create();
    $store = connectedOzonStore($user, [
        'performance_client_id' => 'client',
        'performance_client_secret' => 'secret',
        'performance_connection_status' => 'connected',
    ]);

    SyncRun::query()->create([
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'type' => 'catalog',
        'mode' => 'manual',
        'status' => SyncRun::STATUS_FAILED,
        'records' => 0,
        'error' => 'Ozon refused the catalog request',
        'started_at' => now()->subMinute(),
        'finished_at' => now(),
    ]);

    $this->actingAs($user)
        ->get(route('stores.index'))
        ->assertOk()
        ->assertSee('Ozon Performance API: Connected')
        ->assertSee('Failed')
        ->assertSee('Ozon refused the catalog request');

    $this->actingAs($user)
        ->get(route('stores.edit', $store))
        ->assertOk()
        ->assertSee('Ozon Performance API: Connected')
        ->assertSee('Ozon refused the catalog request');
});
