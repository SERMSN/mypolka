<?php

use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Seller;
use App\Models\SyncError;
use App\Models\SyncRun;
use App\Models\User;
use App\Services\Admin\SystemHealthService;
use Illuminate\Support\Facades\Cache;

function adminSyncSystemAdmin(): Admin
{
    $role = AdminRole::query()->where('code', 'super_admin')->firstOrFail();

    return Admin::query()->firstOrCreate(
        ['email' => 'admin-sync-system@example.com'],
        [
            'role_id' => $role->id,
            'name' => 'Admin Sync System',
            'password' => 'password123',
            'is_active' => true,
        ],
    );
}

function adminSyncSystemStore(): Seller
{
    $owner = User::factory()->create([
        'name' => 'Sync Owner',
        'email' => 'sync-owner@example.com',
    ]);

    return $owner->stores()->create([
        'store_name' => 'Global Sync Store',
        'marketplace' => 'ozon',
        'data_source' => 'ozon',
        'connection_status' => 'connected',
    ]);
}

test('the global sync monitor shows stores, runs and errors across the application', function () {
    $admin = adminSyncSystemAdmin();
    $store = adminSyncSystemStore();
    $run = SyncRun::query()->create([
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'type' => 'catalog',
        'mode' => 'manual',
        'status' => SyncRun::STATUS_FAILED,
        'records' => 0,
        'started_at' => now()->subMinutes(10),
        'finished_at' => now()->subMinutes(5),
        'error' => 'Global sync failure',
    ]);
    SyncError::query()->create([
        'sync_run_id' => $run->id,
        'seller_id' => $store->id,
        'method' => '/v1/product/import',
        'code' => 'SYNC-1',
        'category' => 'network',
        'message' => 'Global sync error message',
        'occurred_at' => now()->subMinutes(5),
    ]);

    $this->actingAs($admin, 'admin')
        ->get(route('admin.sync.index'))
        ->assertOk()
        ->assertSee('Global Sync Store')
        ->assertSee('Sync Owner')
        ->assertSee('Каталог')
        ->assertSee('Global sync error message')
        ->assertSee('Повторить');
});

test('the global sync monitor filters runs by status', function () {
    $admin = adminSyncSystemAdmin();
    $store = adminSyncSystemStore();
    SyncRun::query()->create([
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'type' => 'catalog',
        'mode' => 'manual',
        'status' => SyncRun::STATUS_FAILED,
        'records' => 0,
        'started_at' => now()->subMinutes(10),
        'finished_at' => now()->subMinutes(5),
    ]);
    SyncRun::query()->create([
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'type' => 'prices',
        'mode' => 'manual',
        'status' => SyncRun::STATUS_SUCCESS,
        'records' => 10,
        'started_at' => now()->subMinutes(2),
        'finished_at' => now()->subMinute(),
    ]);

    $response = $this->actingAs($admin, 'admin')
        ->get(route('admin.sync.index', ['run_status' => 'failed']))
        ->assertOk()
        ->assertSee('Каталог');

    $response->assertViewHas('runs', function ($runs): bool {
        return $runs->getCollection()->every(fn (SyncRun $run): bool => $run->status === SyncRun::STATUS_FAILED);
    });
});

test('the system health page shows application, scheduler and infrastructure status', function () {
    $admin = adminSyncSystemAdmin();
    $store = adminSyncSystemStore();
    $store->update(['connection_status' => 'connected']);
    Cache::forever(SystemHealthService::SCHEDULER_HEARTBEAT, now()->toIso8601String());

    $this->actingAs($admin, 'admin')
        ->get(route('admin.system.index'))
        ->assertOk()
        ->assertSee('Состояние системы')
        ->assertSee('Laravel')
        ->assertSee('PHP')
        ->assertSee('Работает')
        ->assertSee('Ozon-магазины');
});
