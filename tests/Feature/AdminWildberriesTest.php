<?php

use App\Jobs\RunWbSync;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Seller;
use App\Models\SyncRun;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

function adminWbAdmin(): Admin
{
    $role = AdminRole::query()->where('code', 'super_admin')->firstOrFail();

    return Admin::query()->firstOrCreate(
        ['email' => 'admin-wb@example.com'],
        [
            'role_id' => $role->id,
            'name' => 'Admin WB',
            'password' => 'password123',
            'is_active' => true,
        ],
    );
}

function adminWbStore(User $user, string $marketplace, string $source, array $extra = []): Seller
{
    return $user->stores()->create(array_merge([
        'store_name' => $marketplace === 'ozon' ? 'Ozon Admin Store' : 'WB Admin Store',
        'marketplace' => $marketplace,
        'data_source' => $source,
        'connection_status' => 'connected',
        'api_key' => 'admin-key-'.$source,
    ], $extra));
}

test('the admin store card shows WB credentials without Ozon-only fields', function () {
    $admin = adminWbAdmin();
    $user = User::factory()->create();
    $wb = adminWbStore($user, 'wildberries', 'wb');
    $ozon = adminWbStore($user, 'ozon', 'ozon', ['client_id' => 'ozon-client']);

    $this->actingAs($admin, 'admin')
        ->get(route('admin.stores.show', $wb))
        ->assertOk()
        ->assertSee('WB API')
        ->assertSee(__('mypolka.admin.stores.connection.apiKey'))
        ->assertDontSee('Client ID')
        ->assertDontSee('Performance Client ID')
        ->assertDontSee('Performance Client Secret');

    $this->actingAs($admin, 'admin')
        ->get(route('admin.stores.show', $ozon))
        ->assertOk()
        ->assertSee('Client ID')
        ->assertSee('Performance Client ID');

    $this->actingAs($admin, 'admin')
        ->get(route('admin.sync.index'))
        ->assertOk()
        ->assertSee($wb->store_name)
        ->assertSee($ozon->store_name)
        ->assertSee(__('mypolka.admin.sync.storesTitle'));
});

test('admin WB check and catalog sync use the WB connection and dispatcher', function () {
    $admin = adminWbAdmin();
    $user = User::factory()->create();
    $token = wbTestToken();
    $store = adminWbStore($user, 'wildberries', 'wb', ['api_key' => $token, 'connection_status' => 'unchecked']);

    Http::fake([
        '*/ping' => Http::response(['Status' => 'OK', 'TS' => now()->toIso8601String()]),
        '*/api/v1/seller-info' => Http::response([
            'name' => 'WB Admin Mock',
            'sid' => '11111111-1111-4111-8111-111111111111',
            'tin' => '7700000001',
            'country' => 'ru',
        ]),
    ]);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.stores.check', $store))
        ->assertRedirect(route('admin.stores.show', $store))
        ->assertSessionHas('status');

    expect($store->fresh()->connection_status)->toBe('connected')
        ->and($store->fresh()->store_name)->toBe('WB Admin Mock');
    Http::assertSentCount(2);

    Queue::fake();
    $this->actingAs($admin, 'admin')
        ->post(route('admin.stores.sync-catalog', $store))
        ->assertRedirect(route('admin.stores.show', $store))
        ->assertSessionHas('status');

    $run = SyncRun::query()->where('seller_id', $store->id)->where('type', 'catalog')->first();
    expect($run)->not->toBeNull()
        ->and($run->marketplace)->toBe('wildberries');
    Queue::assertPushed(RunWbSync::class, fn (RunWbSync $job): bool => $job->syncRunId === $run->id);
});

test('the admin sync monitor accepts WB rating runs and shows both sources', function () {
    $admin = adminWbAdmin();
    $user = User::factory()->create();
    $wb = adminWbStore($user, 'wildberries', 'wb');
    $ozon = adminWbStore($user, 'ozon', 'ozon');

    $this->actingAs($admin, 'admin')
        ->get(route('admin.sync.index', ['run_type' => 'ratings']))
        ->assertOk()
        ->assertSee($wb->store_name)
        ->assertSee($ozon->store_name);
});
