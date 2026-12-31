<?php

use App\Models\Admin;
use App\Models\AdminAuditLog;
use App\Models\AdminRole;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\SyncRun;
use App\Models\User;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Queue;

function adminUsersStoresAdmin(): Admin
{
    $role = AdminRole::query()->where('code', 'super_admin')->firstOrFail();

    return Admin::query()->firstOrCreate(
        ['email' => 'admin-users-stores@example.com'],
        [
            'role_id' => $role->id,
            'name' => 'Admin Users Stores',
            'password' => 'password123',
            'is_active' => true,
        ],
    );
}

function adminUsersStoresSubscription(User $user, string $planCode = 'standard', ?string $period = null, ?string $endsAt = null): Subscription
{
    $plan = SubscriptionPlan::query()->where('code', $planCode)->firstOrFail();

    return Subscription::query()->create([
        'user_id' => $user->id,
        'plan_id' => $plan->id,
        'period' => $period ?? SubscriptionService::PERIOD_MONTHLY,
        'source' => 'manual',
        'starts_at' => now()->subDay(),
        'ends_at' => $endsAt !== null ? now()->parse($endsAt) : now()->addMonth(),
    ]);
}

test('the admin users list searches and filters seller accounts', function () {
    $admin = adminUsersStoresAdmin();
    $alice = User::factory()->create(['name' => 'Alice Seller', 'email' => 'alice@example.com']);
    $bob = User::factory()->create(['name' => 'Bob Seller', 'email' => 'bob@example.com']);
    adminUsersStoresSubscription($alice, 'standard');
    adminUsersStoresSubscription($bob, 'start');
    $alice->stores()->create([
        'store_name' => 'Alice Ozon',
        'marketplace' => 'ozon',
        'data_source' => 'ozon',
    ]);

    $this->actingAs($admin, 'admin')
        ->get(route('admin.users.index', ['search' => 'alice@example.com']))
        ->assertOk()
        ->assertSee('Alice Seller')
        ->assertDontSee('Bob Seller')
        ->assertSee('Активен');

    $this->actingAs($admin, 'admin')
        ->get(route('admin.users.index', ['plan' => 'start']))
        ->assertOk()
        ->assertSee('Bob Seller')
        ->assertDontSee('Alice Seller');

    $this->actingAs($admin, 'admin')
        ->get(route('admin.users.index', ['marketplace' => 'ozon']))
        ->assertOk()
        ->assertSee('Alice Seller')
        ->assertDontSee('Bob Seller');
});

test('the admin user card shows subscription, usage and manual store limit', function () {
    $admin = adminUsersStoresAdmin();
    $user = User::factory()->create(['name' => 'Card Seller', 'email' => 'card@example.com']);
    adminUsersStoresSubscription($user, 'standard');
    $user->stores()->create([
        'store_name' => 'Card Store',
        'marketplace' => 'ozon',
        'data_source' => 'ozon',
    ]);

    $this->actingAs($admin, 'admin')
        ->get(route('admin.users.show', $user))
        ->assertOk()
        ->assertSee('Card Seller')
        ->assertSee('Card Store')
        ->assertSee('Стандарт')
        ->assertSee('Ручной лимит магазинов');
});

test('an administrator can block and unblock a seller account', function () {
    $admin = adminUsersStoresAdmin();
    $user = User::factory()->create(['name' => 'Blocked Seller', 'email' => 'blocked@example.com']);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.users.block', $user))
        ->assertRedirect();

    expect($user->fresh()->blocked_at)->not->toBeNull()
        ->and(AdminAuditLog::query()->where('action', 'admin.users.block')->count())->toBe(1);

    Auth::shouldUse('web');

    $this->post(route('login.store'), [
        'identifier' => 'blocked@example.com',
        'password' => 'password',
    ])->assertSessionHasErrors('identifier');
    $this->assertGuest('web');

    $this->actingAs($admin, 'admin')
        ->post(route('admin.users.unblock', $user))
        ->assertRedirect();

    expect($user->fresh()->blocked_at)->toBeNull()
        ->and(AdminAuditLog::query()->where('action', 'admin.users.unblock')->count())->toBe(1);
});

test('a blocked seller is logged out of the cabinet', function () {
    $user = User::factory()->create(['email' => 'session-blocked@example.com']);
    $user->forceFill(['blocked_at' => now()])->save();

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('error', __('mypolka.auth.blocked'));
});

test('an administrator can override the store limit', function () {
    $admin = adminUsersStoresAdmin();
    $user = User::factory()->create(['email' => 'limit@example.com']);

    $this->actingAs($admin, 'admin')
        ->patch(route('admin.users.store-limit', $user), ['store_limit' => 7])
        ->assertRedirect();

    expect($user->fresh()->store_limit)->toBe(7)
        ->and(AdminAuditLog::query()->where('action', 'admin.users.store_limit')->count())->toBe(1);

    $this->actingAs($admin, 'admin')
        ->patch(route('admin.users.store-limit', $user), ['store_limit' => ''])
        ->assertRedirect();

    expect($user->fresh()->store_limit)->toBeNull();
});

test('the admin stores list and card expose store connection data and credentials', function () {
    $admin = adminUsersStoresAdmin();
    $owner = User::factory()->create(['name' => 'Store Owner', 'email' => 'owner@example.com']);
    $store = $owner->stores()->create([
        'store_name' => 'Admin Visible Store',
        'marketplace' => 'ozon',
        'data_source' => 'ozon',
        'connection_status' => 'connected',
        'client_id' => 'client-id-visible',
        'api_key' => 'api-key-visible',
    ]);

    $this->actingAs($admin, 'admin')
        ->get(route('admin.stores.index', ['search' => 'owner@example.com']))
        ->assertOk()
        ->assertSee('Admin Visible Store')
        ->assertSee('Store Owner');

    $this->actingAs($admin, 'admin')
        ->get(route('admin.stores.show', $store))
        ->assertOk()
        ->assertSee('Admin Visible Store')
        ->assertSee('client-id-visible')
        ->assertSee('api-key-visible')
        ->assertDontSee('name="api_key"', false);
});

test('an administrator can queue a catalog sync and reconciliation for an Ozon store', function () {
    Queue::fake();
    $admin = adminUsersStoresAdmin();
    $owner = User::factory()->create(['email' => 'sync-owner@example.com']);
    $store = $owner->stores()->create([
        'store_name' => 'Sync Store',
        'marketplace' => 'ozon',
        'data_source' => 'ozon',
        'connection_status' => 'connected',
        'client_id' => 'sync-client',
        'api_key' => 'sync-key',
    ]);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.stores.sync-catalog', $store))
        ->assertRedirect(route('admin.stores.show', $store))
        ->assertSessionHas('status', __('mypolka.stores.syncCatalog.queued'));

    $catalogRun = SyncRun::query()
        ->where('seller_id', $store->id)
        ->where('type', 'catalog')
        ->latest('id')
        ->first();
    expect($catalogRun)->not->toBeNull()
        ->and($catalogRun->status)->toBe(SyncRun::STATUS_QUEUED);

    $catalogRun->forceFill([
        'status' => SyncRun::STATUS_SUCCESS,
        'finished_at' => now(),
    ])->save();

    $this->actingAs($admin, 'admin')
        ->post(route('admin.stores.reconcile', $store), ['type' => 'orders'])
        ->assertRedirect(route('admin.stores.show', $store))
        ->assertSessionHas('status', __('mypolka.stores.operations.reconcile.queued'));

    expect(SyncRun::query()
        ->where('seller_id', $store->id)
        ->where('type', 'orders')
        ->where('mode', 'reconciliation')
        ->exists())->toBeTrue();
});
