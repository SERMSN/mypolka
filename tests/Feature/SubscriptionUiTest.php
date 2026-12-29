<?php

use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Subscriptions\SubscriptionService;
use Carbon\CarbonImmutable;

test('the public landing shows public plans and hides the trial plan', function () {
    $this->withSession(['locale' => 'ru'])
        ->get('/')
        ->assertOk()
        ->assertSee('Тарифы')
        ->assertSee('Старт')
        ->assertSee('Стандарт')
        ->assertSee('Про')
        ->assertSee('14 дней бесплатно')
        ->assertSee(__('mypolka.subscription.billing.monthly'))
        ->assertSee(__('mypolka.subscription.billing.annual'))
        ->assertSee(\App\Support\Format::currency(11880))
        ->assertSee(\App\Support\Format::currency(10692))
        ->assertDontSee('Пробный период');
});

test('the profile shows the current plan, expiry and renewal controls', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', 'UTC'));

    $user = User::factory()->create();
    $standard = SubscriptionPlan::query()->where('code', 'standard')->firstOrFail();
    app(SubscriptionService::class)->activate($user, $standard, SubscriptionService::PERIOD_MONTHLY);

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSee(__('mypolka.subscription.card.title'))
        ->assertSee('Стандарт')
        ->assertSee(__('mypolka.subscription.statuses.active'))
        ->assertSee(__('mypolka.subscription.card.until'))
        ->assertSee(__('mypolka.subscription.card.daysLeft', ['days' => \App\Support\Format::number(31)]))
        ->assertSee(__('mypolka.subscription.card.change'))
        ->assertSee(__('mypolka.subscription.card.extend'))
        ->assertSee(route('plans.index'), false)
        ->assertSee(route('subscription.extend'), false);
});

test('the plans page activates and extends a plan without payment', function () {
    $user = User::factory()->create();
    $subscriptions = app(SubscriptionService::class);
    $subscriptions->startTrial($user);

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->get(route('plans.index'))
        ->assertOk()
        ->assertSee('Старт')
        ->assertSee('Стандарт')
        ->assertSee('Про')
        ->assertSee(__('mypolka.subscription.choose'))
        ->assertSee(route('subscription.activate'), false);

    $this->actingAs($user)
        ->post(route('subscription.activate'), [
            'plan' => 'standard',
            'period' => 'annual',
        ])
        ->assertSessionHas('status', __('mypolka.subscription.changed'));

    $subscription = $user->fresh()->subscription()->with('plan')->first();

    expect($subscription->plan->code)->toBe('standard')
        ->and($subscription->period)->toBe(SubscriptionService::PERIOD_ANNUAL);

    $this->actingAs($user)
        ->post(route('subscription.extend'), [
            'plan' => 'standard',
            'period' => 'monthly',
        ])
        ->assertSessionHas('status', __('mypolka.subscription.extended'));

    expect($user->fresh()->subscription()->first()->period)->toBe(SubscriptionService::PERIOD_MONTHLY);
});
