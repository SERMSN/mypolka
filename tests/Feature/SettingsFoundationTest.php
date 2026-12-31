<?php

use App\Models\Setting;
use App\Models\SubscriptionPlan;
use App\Services\Settings\SettingsService;

test('business settings and subscription plans are seeded', function () {
    expect(Setting::query()->count())->toBeGreaterThan(80)
        ->and(Setting::query()->where('key', 'stores.default_limit')->exists())->toBeTrue()
        ->and(Setting::query()->where('key', 'marketplaces.ozon.enabled')->exists())->toBeTrue()
        ->and(Setting::query()->where('key', 'marketplaces.ozon.enabled')->first()->label)->toBe('marketplaces.ozon.enabled')
        ->and(Setting::query()->where('key', 'ozon.sync.types.orders.frequency_minutes')->exists())->toBeTrue()
        ->and(Setting::query()->where('key', 'cabinet.analytics.tax_rate')->exists())->toBeTrue()
        ->and(Setting::query()->where('key', 'like', 'cabinet.demo.%')->doesntExist())->toBeTrue()
        ->and(Setting::query()->where('key', 'subscription.trial_days')->first()->value)->toBe(14)
        ->and(Setting::query()->where('key', 'subscription.expired_visible_products')->first()->value)->toBe(2)
        ->and(Setting::query()->where('key', 'subscription.annual_discount_percent')->first()->value)->toBe(10);

    $plans = SubscriptionPlan::query()->orderBy('sort_order')->get();

    expect($plans->pluck('code')->all())->toBe(['trial', 'start', 'standard', 'pro'])
        ->and($plans->firstWhere('code', 'trial')->is_public)->toBeFalse()
        ->and($plans->firstWhere('code', 'trial')->max_products)->toBeNull()
        ->and($plans->firstWhere('code', 'start')->price_monthly)->toBe('990.00')
        ->and($plans->firstWhere('code', 'start')->max_stores)->toBe(1)
        ->and($plans->firstWhere('code', 'start')->max_marketplaces)->toBe(1)
        ->and($plans->firstWhere('code', 'start')->max_products)->toBe(50)
        ->and($plans->firstWhere('code', 'standard')->price_monthly)->toBe('2990.00')
        ->and($plans->firstWhere('code', 'standard')->max_stores)->toBe(2)
        ->and($plans->firstWhere('code', 'standard')->max_marketplaces)->toBe(2)
        ->and($plans->firstWhere('code', 'standard')->max_products)->toBe(300)
        ->and($plans->firstWhere('code', 'pro')->price_monthly)->toBe('5590.00')
        ->and($plans->firstWhere('code', 'pro')->max_stores)->toBe(10)
        ->and($plans->firstWhere('code', 'pro')->max_marketplaces)->toBe(3)
        ->and($plans->firstWhere('code', 'pro')->max_products)->toBe(750);
});

test('settings service persists values and applies them to runtime config', function () {
    $settings = app(SettingsService::class);

    $settings->set('cabinet.analytics.tax_rate', 0.08);

    expect($settings->get('cabinet.analytics.tax_rate'))->toBe(0.08)
        ->and(Setting::query()->where('key', 'cabinet.analytics.tax_rate')->first()->value)->toBe(0.08)
        ->and(config('cabinet.analytics.tax_rate'))->toBe(0.08);
});

test('seeding defaults does not overwrite an existing setting', function () {
    $settings = app(SettingsService::class);
    $settings->set('subscription.trial_days', 21);

    $settings->seedDefaults();

    expect($settings->get('subscription.trial_days'))->toBe(21);
});

test('disabling a marketplace removes it from the effective marketplace config', function () {
    app(SettingsService::class)->set('marketplaces.wildberries.enabled', false);

    expect(array_keys(config('marketplaces')))->not->toContain('wildberries')
        ->and(array_keys(config('marketplaces')))->toContain('ozon')
        ->and(array_keys(config('marketplaces')))->toContain('yandex_market');
});
