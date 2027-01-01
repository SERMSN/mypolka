<?php

use App\Jobs\RunWbSync;
use App\Models\SyncRun;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

function wbTestToken(array $overrides = []): string
{
    $encode = static fn (array $value): string => rtrim(strtr(base64_encode(json_encode($value)), '+/', '-_'), '=');
    $payload = array_merge([
        'acc' => 3,
        's' => 2 | 4 | 8 | 16 | 32 | 64 | 128 | 2048 | 8192,
        'exp' => now()->addDays(180)->getTimestamp(),
        'sid' => '11111111-1111-4111-8111-111111111111',
        'id' => 'test-jti',
        'c' => 1,
        't' => 1,
        'for' => 'seller',
    ], $overrides);

    return $encode(['alg' => 'HS256', 'typ' => 'JWT']).'.'.$encode($payload).'.test-signature';
}

function fakeWbConnection(array $overrides = []): void
{
    Http::fake(array_merge([
        '*/ping' => Http::response(['Status' => 'OK', 'TS' => now()->toIso8601String()]),
        '*/api/v1/seller-info' => Http::response([
            'name' => 'WB Home Mock',
            'sid' => '11111111-1111-4111-8111-111111111111',
            'tin' => '7700000001',
            'country' => 'ru',
        ]),
    ], $overrides));
}

test('a Wildberries connection stores seller info, token categories and expiry', function () {
    fakeWbConnection();
    $user = User::factory()->create();
    $token = wbTestToken();

    $this->actingAs($user)
        ->post(route('stores.store'), [
            'store_name' => 'WB Store',
            'marketplace' => 'wildberries',
            'api_key' => $token,
            'check' => '1',
        ])
        ->assertRedirect(route('stores.index'))
        ->assertSessionHas('status', __('mypolka.stores.connection.success'));

    $store = $user->stores()->where('store_name', 'WB Home Mock')->first();
    expect($store)->not->toBeNull()
        ->and($store->marketplace)->toBe('wildberries')
        ->and($store->data_source)->toBe('wb')
        ->and($store->connection_status)->toBe('connected')
        ->and($store->connection_error)->toBeNull()
        ->and($store->ozon_company_name)->toBe('WB Home Mock')
        ->and($store->currency_code)->toBe('RUB')
        ->and($store->api_methods)->toContain('questions', 'promotion', 'analytics', 'finance')
        ->and($store->api_key_expires_at)->not->toBeNull()
        ->and($store->roles_checked_at)->not->toBeNull()
        ->and($store->reviewReadAvailable())->toBeTrue()
        ->and($store->reviewReplyAvailable())->toBeTrue();

    Http::assertSent(fn ($request): bool => $request->url() === 'http://common-api.wb-mock.test:8090/ping'
        && $request->hasHeader('Authorization', $token));
    Http::assertSent(fn ($request): bool => $request->url() === 'http://common-api.wb-mock.test:8090/api/v1/seller-info'
        && $request->hasHeader('Authorization', $token));
});

test('a WB connection failure marks the store connection as failed', function () {
    $user = User::factory()->create();
    $store = $user->stores()->create([
        'store_name' => 'WB Store',
        'marketplace' => 'wildberries',
        'data_source' => 'wb',
        'api_key' => wbTestToken(),
    ]);

    Http::fake([
        '*/ping' => Http::response(['title' => 'Unauthorized', 'detail' => 'token is invalid'], 401),
    ]);

    $this->actingAs($user)
        ->post(route('stores.check', $store))
        ->assertRedirect(route('stores.index'))
        ->assertSessionHas('error', __('mypolka.stores.connection.failed'));

    expect($store->fresh()->connection_status)->toBe('error')
        ->and($store->fresh()->connection_error)->toContain('token is invalid');
});

test('a WB store can queue a catalog sync run', function () {
    fakeWbConnection();
    Queue::fake();
    $user = User::factory()->create();
    $store = $user->stores()->create([
        'store_name' => 'WB Store',
        'marketplace' => 'wildberries',
        'data_source' => 'wb',
        'connection_status' => 'connected',
        'api_key' => wbTestToken(),
    ]);

    $this->actingAs($user)
        ->post(route('stores.sync-catalog', $store))
        ->assertRedirect(route('stores.index'))
        ->assertSessionHas('status', __('mypolka.stores.syncCatalog.queued'));

    $run = SyncRun::query()
        ->where('seller_id', $store->id)
        ->where('type', 'catalog')
        ->first();

    expect($run)->not->toBeNull()
        ->and($run->marketplace)->toBe('wildberries')
        ->and($run->status)->toBe(SyncRun::STATUS_QUEUED);
    Queue::assertPushed(RunWbSync::class, fn (RunWbSync $job): bool => $job->syncRunId === $run->id);
});
