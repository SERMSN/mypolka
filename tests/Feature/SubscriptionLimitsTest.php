<?php

use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Stores\StoreLimit;
use App\Services\Subscriptions\SubscriptionService;

test('subscription plans enforce store and marketplace limits', function () {
    $user = User::factory()->create();
    $subscriptions = app(SubscriptionService::class);
    $limit = app(StoreLimit::class);
    $standard = SubscriptionPlan::query()->where('code', 'standard')->firstOrFail();
    $pro = SubscriptionPlan::query()->where('code', 'pro')->firstOrFail();

    $subscriptions->startTrial($user);

    expect($limit->limitFor($user))->toBe(1)
        ->and($limit->marketplaceLimitFor($user))->toBe(1)
        ->and($limit->availableMarketplaces($user))->toBe(['wildberries', 'ozon', 'yandex_market'])
        ->and($limit->canCreate($user, 'ozon'))->toBeTrue();

    $user->stores()->create(['store_name' => 'Ozon', 'marketplace' => 'ozon']);

    expect($limit->canCreate($user, 'ozon'))->toBeFalse()
        ->and($limit->canUseMarketplace($user, 'wildberries'))->toBeFalse()
        ->and($limit->availableMarketplaces($user))->toBe(['ozon']);

    $this->actingAs($user)
        ->get(route('stores.index'))
        ->assertOk()
        ->assertSee(__('mypolka.stores.marketplaceCount', ['count' => 1, 'limit' => 1]));

    $subscriptions->activate($user, $standard, SubscriptionService::PERIOD_MONTHLY);

    expect($limit->limitFor($user))->toBe(2)
        ->and($limit->marketplaceLimitFor($user))->toBe(2)
        ->and($limit->canUseMarketplace($user, 'wildberries'))->toBeTrue()
        ->and($limit->canCreate($user, 'wildberries'))->toBeTrue();

    $user->stores()->create(['store_name' => 'Wildberries', 'marketplace' => 'wildberries']);

    expect($limit->canUseMarketplace($user, 'yandex_market'))->toBeFalse()
        ->and($limit->availableMarketplaces($user))->toBe(['wildberries', 'ozon']);

    $subscriptions->activate($user, $pro, SubscriptionService::PERIOD_MONTHLY);

    expect($limit->limitFor($user))->toBe(10)
        ->and($limit->marketplaceLimitFor($user))->toBe(3)
        ->and($limit->canUseMarketplace($user, 'yandex_market'))->toBeTrue()
        ->and($limit->canCreate($user, 'ozon'))->toBeTrue();

    $user->stores()->create(['store_name' => 'Yandex Market', 'marketplace' => 'yandex_market']);

    config(['marketplaces.test_market' => [
        'enabled' => true,
        'label' => 'Test Marketplace',
        'short_label' => 'Test',
        'color' => '#000000',
        'dot_class' => 'bg-gray-500',
        'connection' => ['api_key' => true, 'client_id' => false],
    ]]);

    expect($limit->canUseMarketplace($user, 'test_market'))->toBeFalse()
        ->and($limit->canCreate($user, 'test_market'))->toBeFalse()
        ->and($limit->availableMarketplaces($user))->toBe(['wildberries', 'ozon', 'yandex_market']);
});

test('a store creation over the trial store limit is rejected', function () {
    $user = User::factory()->create();
    app(SubscriptionService::class)->startTrial($user);

    $this->actingAs($user)
        ->post(route('stores.store'), [
            'store_name' => 'First Store',
            'marketplace' => 'ozon',
        ])
        ->assertRedirect(route('stores.index'));

    $this->actingAs($user)
        ->post(route('stores.store'), [
            'store_name' => 'Second Store',
            'marketplace' => 'ozon',
        ])
        ->assertRedirect(route('stores.index'))
        ->assertSessionHas('error', __('mypolka.stores.limitReached'));

    expect($user->stores()->count())->toBe(1);
});

test('a new marketplace over the plan limit is rejected', function () {
    config(['marketplaces.test_market' => [
        'enabled' => true,
        'label' => 'Test Marketplace',
        'short_label' => 'Test',
        'color' => '#000000',
        'dot_class' => 'bg-gray-500',
        'connection' => ['api_key' => true, 'client_id' => false],
    ]]);

    $user = User::factory()->create();
    $service = app(SubscriptionService::class);
    $pro = SubscriptionPlan::query()->where('code', 'pro')->firstOrFail();

    $service->activate($user, $pro, SubscriptionService::PERIOD_MONTHLY);
    $user->stores()->create(['store_name' => 'Ozon', 'marketplace' => 'ozon']);
    $user->stores()->create(['store_name' => 'Wildberries', 'marketplace' => 'wildberries']);
    $user->stores()->create(['store_name' => 'Yandex Market', 'marketplace' => 'yandex_market']);

    $this->actingAs($user)
        ->post(route('stores.store'), [
            'store_name' => 'Fourth Store',
            'marketplace' => 'test_market',
        ])
        ->assertRedirect(route('stores.index'))
        ->assertSessionHas('error', __('mypolka.stores.marketplaceLimitReached'));

    expect($user->stores()->count())->toBe(3);
});
