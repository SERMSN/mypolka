<?php

use App\Models\Admin;
use App\Models\AdminAuditLog;
use App\Models\AdminRole;
use App\Models\Seller;
use App\Models\Setting;
use App\Models\User;
use App\Services\Cabinet\CabinetReadCache;
use App\Support\Cabinet\CabinetPeriod;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;

function adminCacheAdmin(): Admin
{
    $role = AdminRole::query()->where('code', 'super_admin')->firstOrFail();

    return Admin::query()->firstOrCreate(
        ['email' => 'admin-cache@example.com'],
        [
            'role_id' => $role->id,
            'name' => 'Admin Cache',
            'password' => 'password123',
            'is_active' => true,
        ],
    );
}

function adminCacheStore(string $name = 'Cache Store'): Seller
{
    $owner = User::factory()->create([
        'name' => 'Cache Owner',
        'email' => strtolower(str_replace(' ', '-', $name)).'@example.com',
    ]);

    return $owner->stores()->create([
        'store_name' => $name,
        'marketplace' => 'ozon',
        'data_source' => 'ozon',
    ]);
}

test('the cache page shows cache settings, total and stores', function () {
    $admin = adminCacheAdmin();
    $store = adminCacheStore();

    $this->actingAs($admin, 'admin')
        ->get(route('admin.cache.index'))
        ->assertOk()
        ->assertSee('Кэш')
        ->assertSee('Параметры кэша')
        ->assertSee('Сбросить весь кэш')
        ->assertSee('Cache Store')
        ->assertSee('cabinet.cache.overview_ttl');
});

test('an administrator can change cache parameters', function () {
    $admin = adminCacheAdmin();
    $settings = Setting::query()
        ->whereIn('key', [
            'cabinet.cache.enabled',
            'cabinet.cache.overview_ttl',
            'cabinet.cache.counters_ttl',
            'cabinet.cache.analytics_ttl',
        ])
        ->get()
        ->keyBy('key');
    $payload = [
        $settings['cabinet.cache.enabled']->id => '0',
        $settings['cabinet.cache.overview_ttl']->id => '900',
        $settings['cabinet.cache.counters_ttl']->id => '60',
        $settings['cabinet.cache.analytics_ttl']->id => '600',
    ];

    $this->actingAs($admin, 'admin')
        ->patch(route('admin.cache.update'), ['settings' => $payload])
        ->assertRedirect(route('admin.cache.index'));

    expect(Setting::query()->where('key', 'cabinet.cache.enabled')->first()->value)->toBeFalse()
        ->and(Setting::query()->where('key', 'cabinet.cache.overview_ttl')->first()->value)->toBe(900)
        ->and(Setting::query()->where('key', 'cabinet.cache.counters_ttl')->first()->value)->toBe(60)
        ->and(Setting::query()->where('key', 'cabinet.cache.analytics_ttl')->first()->value)->toBe(600)
        ->and(Config::get('cabinet.cache.enabled'))->toBeFalse()
        ->and(AdminAuditLog::query()->where('action', 'admin.cache.update')->count())->toBe(1);
});

test('the cache parameters are validated', function () {
    $admin = adminCacheAdmin();
    $settings = Setting::query()
        ->whereIn('key', [
            'cabinet.cache.enabled',
            'cabinet.cache.overview_ttl',
            'cabinet.cache.counters_ttl',
            'cabinet.cache.analytics_ttl',
        ])
        ->get()
        ->keyBy('key');
    $payload = [
        $settings['cabinet.cache.enabled']->id => '1',
        $settings['cabinet.cache.overview_ttl']->id => (string) (604801),
        $settings['cabinet.cache.counters_ttl']->id => '120',
        $settings['cabinet.cache.analytics_ttl']->id => '300',
    ];

    $this->actingAs($admin, 'admin')
        ->patch(route('admin.cache.update'), ['settings' => $payload])
        ->assertSessionHasErrors();
});

test('an administrator can hard reset the application cache', function () {
    $admin = adminCacheAdmin();
    Cache::put('cache-test-key', 'value', 60);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.cache.clear'))
        ->assertRedirect(route('admin.cache.index'));

    expect(Cache::has('cache-test-key'))->toBeFalse()
        ->and(AdminAuditLog::query()->where('action', 'admin.cache.clear')->count())->toBe(1);
});

test('an administrator can reset one store cache', function () {
    $admin = adminCacheAdmin();
    $store = adminCacheStore();
    $versionKey = 'cabinet:read:v1:version:store:'.$store->id;
    Cache::forever($versionKey, 'old-token');

    $this->actingAs($admin, 'admin')
        ->post(route('admin.cache.stores.clear', $store))
        ->assertRedirect(route('admin.cache.index'));

    expect(Cache::get($versionKey))->not->toBe('old-token')
        ->and(AdminAuditLog::query()->where('action', 'admin.cache.store.clear')->count())->toBe(1);
});

test('the cache page and its actions require cache permissions', function () {
    $role = AdminRole::query()->firstOrCreate(
        ['code' => 'cache_viewer'],
        [
            'name' => ['ru' => 'Просмотр кэша', 'en' => 'Cache viewer'],
            'permissions' => ['admin.cache.view'],
        ],
    );
    $admin = Admin::query()->create([
        'role_id' => $role->id,
        'name' => 'Cache Viewer',
        'email' => 'cache-viewer@example.com',
        'password' => 'password123',
        'is_active' => true,
    ]);

    $this->actingAs($admin, 'admin')
        ->get(route('admin.cache.index'))
        ->assertOk();

    $this->actingAs($admin, 'admin')
        ->post(route('admin.cache.clear'))
        ->assertForbidden();
});

test('the global cache switch disables cabinet cache writes', function () {
    $store = adminCacheStore('Switch Store');
    $cache = app(CabinetReadCache::class);
    $calls = 0;
    $callback = function () use (&$calls): array {
        $calls++;

        return ['value' => $calls];
    };

    $cache->rememberPeriodRows('cache_switch', $store, CabinetPeriod::Month, 'ozon', $callback);
    $cache->rememberPeriodRows('cache_switch', $store, CabinetPeriod::Month, 'ozon', $callback);
    expect($calls)->toBe(1);

    Config::set('cabinet.cache.enabled', false);
    $cache->rememberPeriodRows('cache_switch', $store, CabinetPeriod::Month, 'ozon', $callback);
    $cache->rememberPeriodRows('cache_switch', $store, CabinetPeriod::Month, 'ozon', $callback);
    expect($calls)->toBe(3);
});
