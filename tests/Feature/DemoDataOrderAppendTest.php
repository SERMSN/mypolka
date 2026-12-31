<?php

use App\Models\User;
use App\Services\DemoDataService;
use Carbon\CarbonImmutable;

test('demo orders can be appended to an existing store up to the current date', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 15:30:00', 'UTC'));

    $user = User::factory()->create();
    $store = $user->stores()->create(['store_name' => 'Append Store', 'marketplace' => 'ozon', 'data_source' => 'demo']);
    $demoData = app(DemoDataService::class);

    expect($demoData->appendOrdersForSeller($store, 5))->toBe(5);

    $orders = $store->orders()->with('items')->get();

    expect($orders)->toHaveCount(5)
        ->and($orders->every(fn ($order): bool => $order->marketplace === 'ozon'))->toBeTrue()
        ->and($orders->every(fn ($order): bool => $order->items->isNotEmpty()))->toBeTrue()
        ->and($orders->pluck('order_number')->unique())->toHaveCount(5)
        ->and($orders->max('ordered_at')->toDateTimeString())->toBe('2026-12-20 15:30:00');

    $demoData->appendOrdersForSeller($store, 2);

    expect($store->orders()->count())->toBe(7)
        ->and($store->orders()->pluck('order_number')->unique())->toHaveCount(7);
});

test('the append demo orders command adds orders to every current store', function () {
    $user = User::factory()->create();
    $store = $user->stores()->create(['store_name' => 'Command Store', 'marketplace' => 'wildberries', 'data_source' => 'demo']);
    $apiStore = $user->stores()->create(['store_name' => 'API Store', 'marketplace' => 'ozon', 'data_source' => 'ozon']);

    $this->artisan('demo:append-orders', ['--min' => 2, '--max' => 2])
        ->expectsOutputToContain('Accounts:')
        ->expectsOutputToContain('Store #'.$store->id)
        ->assertSuccessful();

    expect($store->orders()->count())->toBe(2)
        ->and($apiStore->orders()->count())->toBe(0);
});

test('demo data service never writes to API-source stores', function () {
    $user = User::factory()->create();
    $apiStore = $user->stores()->create(['store_name' => 'Protected API Store', 'marketplace' => 'ozon', 'data_source' => 'ozon']);
    $demoData = app(DemoDataService::class);

    $demoData->seedForSeller($apiStore);

    expect($demoData->appendOrdersForSeller($apiStore, 5))->toBe(0)
        ->and($apiStore->orders()->count())->toBe(0);
});

test('the database seeder keeps Demo Seller free of demo stores and seeds the API house-hold store', function () {
    $this->seed(Database\Seeders\DatabaseSeeder::class);

    $user = User::query()->where('email', 'demo@mypolka.test')->first();

    expect($user)->not->toBeNull()
        ->and($user->stores()->where('data_source', 'demo')->count())->toBe(0)
        ->and($user->stores()->where('client_id', '1000003')->count())->toBe(1);
});
