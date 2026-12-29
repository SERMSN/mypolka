<?php

use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Subscriptions\SubscriptionService;
use Carbon\CarbonImmutable;

test('a new registration receives a 14-day trial subscription', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', 'UTC'));

    $this->post('/register', [
        'email' => 'trial@example.com',
        'phone' => '+7 (999) 123-45-67',
        'inn' => '1234567890',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertRedirect(route('stores.create'));

    $user = User::query()->where('email', 'trial@example.com')->firstOrFail();
    $subscription = $user->subscription()->with('plan')->first();
    $service = app(SubscriptionService::class);

    expect($subscription)->not->toBeNull()
        ->and($subscription->period)->toBe(SubscriptionService::PERIOD_TRIAL)
        ->and($subscription->source)->toBe('registration')
        ->and($subscription->plan->code)->toBe('trial')
        ->and($subscription->starts_at->toDateTimeString())->toBe('2026-12-15 10:00:00')
        ->and($subscription->ends_at->toDateTimeString())->toBe('2026-12-29 10:00:00')
        ->and($service->status($user))->toBe(SubscriptionService::STATUS_TRIAL)
        ->and($service->daysRemaining($user))->toBe(14);
});

test('existing accounts receive standard for one month without duplicates', function () {
    $first = User::factory()->create();
    $second = User::factory()->create();
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', 'UTC'));

    $service = app(SubscriptionService::class);

    expect($service->backfillExistingAccounts())->toBe(2);
    expect($service->backfillExistingAccounts())->toBe(0);

    foreach ([$first, $second] as $user) {
        $subscription = $user->fresh()->subscription()->with('plan')->first();

        expect($subscription)->not->toBeNull()
            ->and($subscription->plan->code)->toBe('standard')
            ->and($subscription->period)->toBe(SubscriptionService::PERIOD_MONTHLY)
            ->and($subscription->source)->toBe('existing_account')
            ->and($subscription->ends_at->toDateTimeString())->toBe('2027-01-15 10:00:00');
    }
});

test('subscription activation, extension, switching and expiry use calendar periods', function () {
    $user = User::factory()->create();
    $service = app(SubscriptionService::class);
    $standard = SubscriptionPlan::query()->where('code', 'standard')->firstOrFail();
    $pro = SubscriptionPlan::query()->where('code', 'pro')->firstOrFail();

    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', 'UTC'));

    $subscription = $service->activate($user, $standard, SubscriptionService::PERIOD_MONTHLY);

    expect($subscription->plan->code)->toBe('standard')
        ->and($subscription->ends_at->toDateTimeString())->toBe('2027-01-15 10:00:00')
        ->and($service->status($user))->toBe(SubscriptionService::STATUS_ACTIVE);

    $subscription = $service->extend($user, $standard, SubscriptionService::PERIOD_MONTHLY);

    expect($subscription->ends_at->toDateTimeString())->toBe('2027-02-15 10:00:00');

    $subscription = $service->activate($user, $pro, SubscriptionService::PERIOD_ANNUAL);

    expect($subscription->plan->code)->toBe('pro')
        ->and($subscription->period)->toBe(SubscriptionService::PERIOD_ANNUAL)
        ->and($subscription->ends_at->toDateTimeString())->toBe('2027-12-15 10:00:00');

    $this->travelTo(CarbonImmutable::parse('2028-01-01 10:00:00', 'UTC'));

    expect($service->status($user))->toBe(SubscriptionService::STATUS_EXPIRED)
        ->and($service->daysRemaining($user))->toBe(0);

    $subscription = $service->extend($user, $pro, SubscriptionService::PERIOD_MONTHLY);

    expect($subscription->ends_at->toDateTimeString())->toBe('2028-02-01 10:00:00')
        ->and($service->status($user))->toBe(SubscriptionService::STATUS_ACTIVE);
});
