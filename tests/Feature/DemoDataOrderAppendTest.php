<?php

use App\Models\User;
use App\Services\DemoDataService;
use Carbon\CarbonImmutable;

test('demo orders can be appended to an existing store up to the current date', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 15:30:00', 'UTC'));

    $user = User::factory()->create();
    $store = $user->stores()->create(['store_name' => 'Append Store', 'marketplace' => 'ozon']);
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
    $store = $user->stores()->create(['store_name' => 'Command Store', 'marketplace' => 'wildberries']);

    $this->artisan('demo:append-orders', ['--min' => 2, '--max' => 2])
        ->expectsOutputToContain('Accounts:')
        ->expectsOutputToContain('Store #'.$store->id)
        ->assertSuccessful();

    expect($store->orders()->count())->toBe(2);
});
