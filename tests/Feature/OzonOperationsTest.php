<?php

use App\Jobs\RunOzonSync;
use App\Models\Seller;
use App\Models\SyncRun;
use App\Models\User;
use App\Services\Ozon\OzonConnectionService;
use App\Services\Ozon\OzonOrderSyncService;
use App\Services\Ozon\OzonSyncRunner;
use App\Services\Sync\SyncRecorder;
use App\Support\Sync\SyncErrorCategory;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

function operationsStore(User $user, array $overrides = []): Seller
{
    return $user->stores()->create(array_merge([
        'store_name' => 'Operations Store',
        'marketplace' => 'ozon',
        'data_source' => 'ozon',
        'client_id' => '1000001',
        'api_key' => 'mock-ozon-api-key',
        'connection_status' => 'connected',
    ], $overrides));
}

function operationsRun(Seller $store, string $type, string $status, array $overrides = []): SyncRun
{
    return SyncRun::query()->create(array_merge([
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'type' => $type,
        'mode' => 'manual',
        'status' => $status,
        'records' => 1,
        'started_at' => now()->subMinutes(5),
        'finished_at' => now(),
    ], $overrides));
}

test('sync errors are classified into diagnostic categories', function () {
    expect(SyncErrorCategory::classify(401, 'UNAUTHENTICATED'))->toBe(SyncErrorCategory::Credentials)
        ->and(SyncErrorCategory::classify(403, 'REVIEWS_SUBSCRIPTION_REQUIRED'))->toBe(SyncErrorCategory::Subscription)
        ->and(SyncErrorCategory::classify(403, 'ACCESS_DENIED'))->toBe(SyncErrorCategory::Permission)
        ->and(SyncErrorCategory::classify(403, 'Invalid API key'))->toBe(SyncErrorCategory::Credentials)
        ->and(SyncErrorCategory::classify(429, 'Too many requests'))->toBe(SyncErrorCategory::RateLimit)
        ->and(SyncErrorCategory::classify(500, 'Internal error'))->toBe(SyncErrorCategory::Server)
        ->and(SyncErrorCategory::classify(0, 'Connection timed out'))->toBe(SyncErrorCategory::Network)
        ->and(SyncErrorCategory::classify(400, 'Bad request'))->toBe(SyncErrorCategory::Request);

    $user = User::factory()->create();
    $store = operationsStore($user);
    $run = operationsRun($store, 'orders', SyncRun::STATUS_FAILED);
    $error = (new SyncRecorder($run))->error('/v4/posting/fbs/list', null, 403, 'ACCESS_DENIED');

    expect($error->fresh()->category)->toBe('permission')
        ->and($error->fresh()->categoryLabel())->toBe(__('mypolka.sync.error_categories.permission'));
});

test('the connection check stores key role methods and review access diagnostics', function () {
    Http::fake([
        '*/v1/roles' => Http::response([
            'expires_at' => '2027-12-31T23:59:59Z',
            'roles' => [
                ['name' => 'Seller API', 'methods' => [
                    '/v1/roles',
                    '/v1/seller/info',
                    'v2/review/list',
                    '/v1/review/comment/list',
                    '/v1/review/comment/create',
                ]],
            ],
        ]),
        '*/v1/seller/info' => Http::response([
            'company' => ['name' => 'Operations Store', 'currency' => 'RUB'],
            'subscription' => ['is_premium' => true, 'type' => 'PREMIUM_PRO'],
        ]),
    ]);

    $user = User::factory()->create();
    $store = operationsStore($user);
    $result = app(OzonConnectionService::class)->check($store);
    $store->refresh();

    expect($result['ok'])->toBeTrue()
        ->and($store->api_methods)->toContain('/v2/review/list')
        ->and($store->api_methods)->toContain('/v1/review/comment/create')
        ->and($store->roles_checked_at)->not->toBeNull()
        ->and($store->reviewReadAvailable())->toBeTrue()
        ->and($store->reviewReplyAvailable())->toBeTrue();
});

test('the connection check reports missing review methods without granting review access', function () {
    Http::fake([
        '*/v1/roles' => Http::response([
            'roles' => [['name' => 'Seller API', 'methods' => ['/v1/roles', '/v1/seller/info']]],
        ]),
        '*/v1/seller/info' => Http::response([
            'company' => ['name' => 'Operations Store', 'currency' => 'RUB'],
            'subscription' => ['is_premium' => false, 'type' => 'STANDARD'],
        ]),
    ]);

    $user = User::factory()->create();
    $limited = operationsStore($user);
    app(OzonConnectionService::class)->check($limited);
    $limited->refresh();

    expect($limited->reviewReadAvailable())->toBeFalse()
        ->and($limited->reviewReplyAvailable())->toBeFalse();
});

test('a review permission 403 is classified and does not fail the sync run', function () {
    config(['ozon.sync.rate_limit.enabled' => false]);
    Http::fake([
        '*/v2/review/list' => Http::response([
            'code' => 7,
            'message' => 'ACCESS_DENIED',
            'details' => [],
        ], 403),
    ]);

    $user = User::factory()->create();
    $store = operationsStore($user);
    $run = operationsRun($store, 'reviews', SyncRun::STATUS_QUEUED, [
        'mode' => 'initial',
        'started_at' => null,
        'finished_at' => null,
    ]);

    $result = app(OzonSyncRunner::class)->run($run);
    $run->refresh();

    expect($result['failed'])->toBeFalse()
        ->and($run->status)->toBe(SyncRun::STATUS_SUCCESS)
        ->and($run->errors()->count())->toBe(0)
        ->and($store->fresh()->reviews_unavailable)->toBeTrue()
        ->and($store->fresh()->reviews_unavailable_reason)->toBe('permission');
});

test('an invalid key 403 records a credentials error and fails the review sync run', function () {
    config(['ozon.sync.rate_limit.enabled' => false]);
    Http::fake([
        '*/v2/review/list' => Http::response([
            'code' => 7,
            'message' => 'Invalid API key',
            'details' => [],
        ], 403),
    ]);

    $user = User::factory()->create();
    $store = operationsStore($user);
    $run = operationsRun($store, 'reviews', SyncRun::STATUS_QUEUED, [
        'mode' => 'initial',
        'started_at' => null,
        'finished_at' => null,
    ]);

    $result = app(OzonSyncRunner::class)->run($run);
    $run->refresh();

    expect($result['failed'])->toBeTrue()
        ->and($run->status)->toBe(SyncRun::STATUS_FAILED)
        ->and($run->errors()->first()->category)->toBe('credentials')
        ->and($store->fresh()->reviews_unavailable)->toBeTrue()
        ->and($store->fresh()->reviews_unavailable_reason)->toBe('credentials');
});

test('the scheduler queues a reconciliation after the reconciliation interval', function () {
    Queue::fake();
    config([
        'ozon.sync.types' => [
            'catalog' => ['enabled' => true, 'frequency_minutes' => 60],
        ],
        'ozon.sync.reconciliation_frequency_minutes' => 10080,
    ]);

    $user = User::factory()->create();
    $store = operationsStore($user);
    $first = operationsRun($store, 'catalog', SyncRun::STATUS_SUCCESS, [
        'finished_at' => CarbonImmutable::now()->subDays(8),
        'started_at' => CarbonImmutable::now()->subDays(8)->subMinute(),
    ]);
    $first->forceFill(['created_at' => CarbonImmutable::now()->subDays(8)])->save();

    $this->artisan('ozon:sync-dispatch')->assertSuccessful();
    $queued = SyncRun::query()->where('seller_id', $store->id)->latest('id')->first();

    expect($queued)->not->toBeNull()
        ->and($queued->mode)->toBe('reconciliation')
        ->and($queued->status)->toBe(SyncRun::STATUS_QUEUED);
});

test('a reconciliation run ignores the incremental order lookback', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-27 12:00:00', 'UTC'));
    $user = User::factory()->create();
    $store = operationsStore($user);
    $previous = operationsRun($store, 'orders', SyncRun::STATUS_SUCCESS, [
        'mode' => 'incremental',
        'finished_at' => CarbonImmutable::now()->subHour(),
        'started_at' => CarbonImmutable::now()->subHours(2),
    ]);
    $run = operationsRun($store, 'orders', SyncRun::STATUS_QUEUED, [
        'mode' => 'reconciliation',
        'started_at' => null,
        'finished_at' => null,
    ]);

    Http::fake([
        '*/v4/posting/fbs/list' => Http::response(['cursor' => '', 'has_next' => false, 'postings' => []]),
        '*/v3/posting/fbo/list' => Http::response(['cursor' => '', 'has_next' => false, 'postings' => []]),
    ]);

    app(OzonOrderSyncService::class)->sync($store, new SyncRecorder($run));

    expect($previous->fresh()->mode)->toBe('incremental');

    Http::assertSent(function (Request $request): bool {
        if (! str_contains($request->url(), '/v4/posting/fbs/list')) {
            return false;
        }

        $since = data_get($request->data(), 'filter.since');

        return is_string($since)
            && CarbonImmutable::parse($since)->lte(CarbonImmutable::parse('2026-01-01 00:00:00', 'UTC'));
    });
});

test('the operations page shows diagnostics and run history and can retry and reconcile', function () {
    Queue::fake();
    $user = User::factory()->create();
    $store = operationsStore($user);
    $failed = operationsRun($store, 'orders', SyncRun::STATUS_FAILED, [
        'mode' => 'incremental',
        'error' => 'Ozon API timeout',
    ]);
    $failed->errors()->create([
        'seller_id' => $store->id,
        'method' => '/v4/posting/fbs/list',
        'code' => '500',
        'category' => 'server',
        'message' => 'Ozon API timeout',
        'occurred_at' => now(),
    ]);

    $this->actingAs($user)
        ->get(route('stores.operations', $store))
        ->assertOk()
        ->assertSee(__('mypolka.stores.operations.title'))
        ->assertSee($store->store_name)
        ->assertSee(__('mypolka.stores.operations.retry.button'))
        ->assertDontSee(route('stores.edit', $store), false);

    $this->actingAs($user)
        ->getJson(route('api.stores.operations.runs', $store))
        ->assertOk()
        ->assertJsonPath('data.0.type', 'orders')
        ->assertJsonPath('data.0.status', SyncRun::STATUS_FAILED)
        ->assertJsonPath('data.0.can_retry', true)
        ->assertJsonPath('data.0.error_category', __('mypolka.sync.error_categories.server'));

    $this->actingAs($user)
        ->getJson(route('api.stores.operations.errors', $store))
        ->assertOk()
        ->assertJsonPath('data.0.category', __('mypolka.sync.error_categories.server'));

    $this->actingAs($user)
        ->post(route('stores.sync-runs.retry', ['store' => $store, 'run' => $failed]))
        ->assertRedirect(route('stores.operations', $store))
        ->assertSessionHas('status', __('mypolka.stores.operations.retry.queued'));

    $retried = SyncRun::query()->where('seller_id', $store->id)->latest('id')->first();

    expect($retried)->not->toBeNull()
        ->and($retried->type)->toBe('orders')
        ->and($retried->mode)->toBe('incremental')
        ->and($retried->status)->toBe(SyncRun::STATUS_QUEUED)
        ->and(Queue::pushed(RunOzonSync::class))->toHaveCount(1);

    $retried->forceFill(['status' => SyncRun::STATUS_SUCCESS, 'finished_at' => now()])->save();

    $this->actingAs($user)
        ->post(route('stores.reconcile', $store), ['type' => 'orders'])
        ->assertRedirect(route('stores.operations', $store))
        ->assertSessionHas('status', __('mypolka.stores.operations.reconcile.queued'));

    $reconciled = SyncRun::query()->where('seller_id', $store->id)->latest('id')->first();

    expect($reconciled)->not->toBeNull()
        ->and($reconciled->type)->toBe('orders')
        ->and($reconciled->mode)->toBe('reconciliation')
        ->and($reconciled->status)->toBe(SyncRun::STATUS_QUEUED)
        ->and(Queue::pushed(RunOzonSync::class))->toHaveCount(2);
});

test('the operations page and sync actions are owner scoped', function () {
    $owner = User::factory()->create();
    $store = operationsStore($owner);
    $failed = operationsRun($store, 'orders', SyncRun::STATUS_FAILED);
    $other = User::factory()->create();
    $other->stores()->create(['store_name' => 'Other', 'marketplace' => 'ozon']);

    $this->actingAs($other)->get(route('stores.operations', $store))->assertNotFound();
    $this->actingAs($other)->getJson(route('api.stores.operations.runs', $store))->assertNotFound();
    $this->actingAs($other)->getJson(route('api.stores.operations.errors', $store))->assertNotFound();
    $this->actingAs($other)->post(route('stores.sync-runs.retry', ['store' => $store, 'run' => $failed]))->assertNotFound();
    $this->actingAs($other)->post(route('stores.reconcile', $store), ['type' => 'orders'])->assertNotFound();
});

test('changing Ozon credentials clears stored role and review diagnostics', function () {
    $user = User::factory()->create();
    $store = operationsStore($user, [
        'api_methods' => ['/v1/roles', '/v2/review/list'],
        'roles_checked_at' => now(),
        'reviews_synced_at' => now(),
        'reviews_unavailable' => true,
        'reviews_unavailable_reason' => 'permission',
    ]);

    $this->actingAs($user)
        ->patch(route('stores.update', $store), [
            'store_name' => $store->store_name,
            'marketplace' => 'ozon',
            'client_id' => $store->client_id,
            'api_key' => 'another-key',
        ])
        ->assertRedirect(route('stores.index'));

    $store->refresh();

    expect($store->api_methods)->toBeNull()
        ->and($store->roles_checked_at)->toBeNull()
        ->and($store->reviews_synced_at)->toBeNull()
        ->and($store->reviews_unavailable)->toBeFalse()
        ->and($store->reviews_unavailable_reason)->toBeNull();
});

test('store settings show API role diagnostics and the operations link', function () {
    $user = User::factory()->create();
    $store = operationsStore($user, [
        'subscription_type' => 'PREMIUM_PRO',
        'currency_code' => 'RUB',
        'api_key_expires_at' => now()->addMonth(),
        'api_methods' => ['/v1/roles', '/v1/seller/info'],
        'roles_checked_at' => now(),
    ]);

    $this->actingAs($user)
        ->get(route('stores.edit', $store))
        ->assertOk()
        ->assertSee('PREMIUM_PRO')
        ->assertSee(__('mypolka.stores.connection.reviewRead'))
        ->assertSee(__('mypolka.stores.connection.notAvailable'))
        ->assertSee(route('stores.operations', $store), false);
});

test('the sidebar links to sync operations for the active Ozon store', function () {
    $user = User::factory()->create();
    $store = operationsStore($user);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee(__('mypolka.nav.sync'))
        ->assertSee(route('stores.operations', $store, false), false)
        ->assertSeeInOrder([
            __('mypolka.sidebar.tools'),
            __('mypolka.nav.sync'),
        ]);
});

test('the all stores sync page lists latest runs and errors for every Ozon store', function () {
    $user = User::factory()->create();
    $first = operationsStore($user, ['store_name' => 'Nordic Operations']);
    $second = operationsStore($user, ['store_name' => 'Auto Operations']);

    $failed = operationsRun($first, 'orders', SyncRun::STATUS_FAILED, [
        'records' => 42,
        'error' => 'Orders sync failed',
    ]);
    (new SyncRecorder($failed))->error('/v4/posting/fbs/list', null, 500, 'Orders sync failed');
    operationsRun($second, 'reviews', SyncRun::STATUS_SUCCESS, ['records' => 7]);

    $this->actingAs($user)
        ->post(route('stores.activate-all'))
        ->assertRedirect(route('dashboard'));

    $this->get(route('stores.operations.all'))
        ->assertOk()
        ->assertSee(__('mypolka.nav.sync'))
        ->assertSee('Nordic Operations')
        ->assertSee('Auto Operations')
        ->assertSee('/v4/posting/fbs/list')
        ->assertSee('Orders sync failed')
        ->assertSee(route('stores.operations', $first), false)
        ->assertSee(route('stores.operations', $second), false)
        ->assertSeeInOrder([
            __('mypolka.sidebar.tools'),
            __('mypolka.nav.sync'),
        ]);
});

test('the all stores sidebar links to the aggregate sync page', function () {
    $user = User::factory()->create();
    operationsStore($user);
    operationsStore($user, ['store_name' => 'Second Ozon']);

    $this->actingAs($user)
        ->post(route('stores.activate-all'))
        ->assertRedirect(route('dashboard'));

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('stores.operations.all', [], false), false);
});

test('the operations runs API supports filters, sorting and pagination', function () {
    $user = User::factory()->create();
    $store = operationsStore($user);

    for ($i = 1; $i <= 12; $i++) {
        operationsRun($store, $i <= 7 ? 'orders' : 'finance', $i % 2 === 0
            ? SyncRun::STATUS_SUCCESS
            : SyncRun::STATUS_FAILED, [
                'records' => $i,
                'finished_at' => now()->subMinutes($i),
                'started_at' => now()->subMinutes($i + 1),
            ]);
    }

    $this->actingAs($user)
        ->getJson(route('api.stores.operations.runs', $store).'?page=2&per_page=10')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.current_page', 2)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonPath('meta.total', 12);

    $this->actingAs($user)
        ->getJson(route('api.stores.operations.runs', $store).'?type=orders&status=failed&sort=records&dir=desc')
        ->assertOk()
        ->assertJsonCount(4, 'data')
        ->assertJsonPath('state.filters.type', 'orders')
        ->assertJsonPath('state.filters.status', 'failed')
        ->assertJsonPath('state.sort', 'records')
        ->assertJsonPath('state.dir', 'desc')
        ->assertJsonPath('data.0.records', '7');
});

test('the operations errors API supports category and type filters', function () {
    $user = User::factory()->create();
    $store = operationsStore($user);
    $orderRun = operationsRun($store, 'orders', SyncRun::STATUS_FAILED);
    $financeRun = operationsRun($store, 'finance', SyncRun::STATUS_FAILED);

    $orderRun->errors()->create([
        'seller_id' => $store->id,
        'method' => '/v4/posting/fbs/list',
        'code' => '500',
        'category' => 'server',
        'message' => 'Server error',
        'occurred_at' => now()->subMinute(),
    ]);
    $financeRun->errors()->create([
        'seller_id' => $store->id,
        'method' => '/v1/finance/balance',
        'code' => '403',
        'category' => 'permission',
        'message' => 'Access denied',
        'occurred_at' => now(),
    ]);

    $this->actingAs($user)
        ->getJson(route('api.stores.operations.errors', $store).'?category=permission&type=finance&sort=occurred&dir=desc')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('state.filters.category', 'permission')
        ->assertJsonPath('state.filters.type', 'finance')
        ->assertJsonPath('data.0.category', __('mypolka.sync.error_categories.permission'))
        ->assertJsonPath('data.0.run_type', __('mypolka.sync.types.finance'));
});
