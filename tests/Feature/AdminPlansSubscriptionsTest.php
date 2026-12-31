<?php

use App\Models\Admin;
use App\Models\AdminAuditLog;
use App\Models\AdminRole;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Subscriptions\SubscriptionService;

function adminPlansTestAdmin(): Admin
{
    $role = AdminRole::query()->where('code', 'super_admin')->firstOrFail();

    return Admin::query()->firstOrCreate(
        ['email' => 'admin-plans@example.com'],
        [
            'role_id' => $role->id,
            'name' => 'Admin Plans',
            'password' => 'password123',
            'is_active' => true,
        ],
    );
}

function adminPlansTestSubscription(User $user, string $planCode, array $overrides = []): Subscription
{
    $plan = SubscriptionPlan::query()->where('code', $planCode)->firstOrFail();

    return Subscription::query()->create(array_merge([
        'user_id' => $user->id,
        'plan_id' => $plan->id,
        'period' => SubscriptionService::PERIOD_MONTHLY,
        'source' => 'manual',
        'starts_at' => now()->subDays(5),
        'ends_at' => now()->addMonth(),
    ], $overrides));
}

test('an administrator can create, edit and delete an unused plan', function () {
    $admin = adminPlansTestAdmin();

    $this->actingAs($admin, 'admin')
        ->post(route('admin.plans.store'), [
            'code' => 'Business',
            'name' => ['ru' => 'Бизнес', 'en' => 'Business'],
            'description' => ['ru' => 'Для растущих команд', 'en' => 'For growing teams'],
            'price_monthly' => 9990,
            'max_stores' => 20,
            'max_marketplaces' => 3,
            'max_products' => 1000,
            'is_active' => '1',
            'is_public' => '1',
            'sort_order' => 40,
        ])
        ->assertRedirect(route('admin.plans.index'));

    $plan = SubscriptionPlan::query()->where('code', 'business')->firstOrFail();

    expect($plan->localizedName('ru'))->toBe('Бизнес')
        ->and($plan->price_monthly)->toBe('9990.00')
        ->and($plan->max_stores)->toBe(20)
        ->and($plan->max_products)->toBe(1000)
        ->and(AdminAuditLog::query()->where('action', 'admin.plans.create')->count())->toBe(1);

    $this->actingAs($admin, 'admin')
        ->patch(route('admin.plans.update', $plan), [
            'name' => ['ru' => 'Бизнес Плюс', 'en' => 'Business Plus'],
            'description' => ['ru' => 'Новое описание', 'en' => 'New description'],
            'price_monthly' => 10990,
            'max_stores' => 25,
            'max_marketplaces' => 4,
            'max_products' => 1500,
            'is_active' => '1',
            'is_public' => '0',
            'sort_order' => 41,
        ])
        ->assertRedirect(route('admin.plans.index'));

    $plan->refresh();

    expect($plan->code)->toBe('business')
        ->and($plan->localizedName('ru'))->toBe('Бизнес Плюс')
        ->and($plan->price_monthly)->toBe('10990.00')
        ->and($plan->is_public)->toBeFalse()
        ->and(AdminAuditLog::query()->where('action', 'admin.plans.update')->count())->toBe(1);

    $this->actingAs($admin, 'admin')
        ->delete(route('admin.plans.destroy', $plan))
        ->assertRedirect(route('admin.plans.index'));

    expect(SubscriptionPlan::query()->where('code', 'business')->exists())->toBeFalse()
        ->and(AdminAuditLog::query()->where('action', 'admin.plans.delete')->count())->toBe(1);
});

test('plans with subscriptions and system plans cannot be deleted', function () {
    $admin = adminPlansTestAdmin();
    $user = User::factory()->create(['email' => 'plan-used@example.com']);
    adminPlansTestSubscription($user, 'standard');
    $standard = SubscriptionPlan::query()->where('code', 'standard')->firstOrFail();
    $trial = SubscriptionPlan::query()->where('code', 'trial')->firstOrFail();

    $this->actingAs($admin, 'admin')
        ->delete(route('admin.plans.destroy', $standard))
        ->assertSessionHas('error', __('mypolka.admin.plans.cannotDeleteUsed'));
    $this->assertModelExists($standard);

    $this->actingAs($admin, 'admin')
        ->delete(route('admin.plans.destroy', $trial))
        ->assertSessionHas('error', __('mypolka.admin.plans.cannotDeleteSystem'));
    $this->assertModelExists($trial);
});

test('the admin subscriptions list searches and filters subscriptions', function () {
    $admin = adminPlansTestAdmin();
    $active = User::factory()->create(['name' => 'Active Subscriber', 'email' => 'active-sub@example.com']);
    $expired = User::factory()->create(['name' => 'Expired Subscriber', 'email' => 'expired-sub@example.com']);
    adminPlansTestSubscription($active, 'standard');
    adminPlansTestSubscription($expired, 'pro', [
        'source' => 'registration',
        'ends_at' => now()->subDay(),
    ]);

    $this->actingAs($admin, 'admin')
        ->get(route('admin.subscriptions.index', ['search' => 'active-sub@example.com']))
        ->assertOk()
        ->assertSee('Active Subscriber')
        ->assertDontSee('Expired Subscriber');

    $this->actingAs($admin, 'admin')
        ->get(route('admin.subscriptions.index', ['status' => 'expired']))
        ->assertOk()
        ->assertSee('Expired Subscriber')
        ->assertDontSee('Active Subscriber');

    $this->actingAs($admin, 'admin')
        ->get(route('admin.subscriptions.index', ['source' => 'registration']))
        ->assertOk()
        ->assertSee('Expired Subscriber')
        ->assertDontSee('Active Subscriber');
});

test('an administrator can assign, extend, change the end date and revoke a subscription', function () {
    $admin = adminPlansTestAdmin();
    $user = User::factory()->create(['email' => 'managed-sub@example.com']);
    adminPlansTestSubscription($user, 'standard', [
        'ends_at' => now()->addMonth(),
    ]);

    $this->actingAs($admin, 'admin')
        ->get(route('admin.subscriptions.show', $user))
        ->assertOk()
        ->assertSee(__('mypolka.admin.subscriptions.currentTitle'))
        ->assertSee(__('mypolka.admin.subscriptions.actions.activateTitle'));

    $this->actingAs($admin, 'admin')
        ->post(route('admin.subscriptions.activate', $user), [
            'plan' => 'pro',
            'period' => 'annual',
            'reason' => 'Переход на годовой Pro',
        ])
        ->assertRedirect(route('admin.subscriptions.show', $user));

    $subscription = Subscription::query()->where('user_id', $user->id)->firstOrFail();
    expect($subscription->plan->code)->toBe('pro')
        ->and($subscription->period)->toBe(SubscriptionService::PERIOD_ANNUAL)
        ->and($subscription->source)->toBe('manual')
        ->and($subscription->ends_at->isFuture())->toBeTrue()
        ->and(AdminAuditLog::query()->where('action', 'admin.subscriptions.activate')->count())->toBe(1);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.subscriptions.extend', $user), [
            'period' => 'monthly',
            'reason' => 'Продление для теста',
        ])
        ->assertRedirect(route('admin.subscriptions.show', $user));

    $subscription->refresh();
    expect($subscription->ends_at->greaterThan(now()->addYear()))->toBeTrue()
        ->and(AdminAuditLog::query()->where('action', 'admin.subscriptions.extend')->count())->toBe(1);

    $manualEnd = now()->addMonths(3)->startOfMinute();
    $this->actingAs($admin, 'admin')
        ->patch(route('admin.subscriptions.ends-at', $user), [
            'ends_at' => $manualEnd->format('Y-m-d\TH:i'),
            'reason' => 'Ручной срок по договорённости',
        ])
        ->assertRedirect(route('admin.subscriptions.show', $user));

    $subscription->refresh();
    expect($subscription->ends_at->equalTo($manualEnd))->toBeTrue()
        ->and(AdminAuditLog::query()->where('action', 'admin.subscriptions.ends_at')->count())->toBe(1);

    $this->actingAs($admin, 'admin')
        ->post(route('admin.subscriptions.revoke', $user), [
            'reason' => 'Отзыв подписки',
        ])
        ->assertRedirect(route('admin.subscriptions.show', $user));

    $subscription->refresh();
    expect($subscription->ends_at->isPast())->toBeTrue()
        ->and(AdminAuditLog::query()->where('action', 'admin.subscriptions.revoke')->count())->toBe(1)
        ->and(AdminAuditLog::query()->where('action', 'admin.subscriptions.revoke')->first()->reason)->toBe('Отзыв подписки');
});

test('admin subscription changes require a reason', function () {
    $admin = adminPlansTestAdmin();
    $user = User::factory()->create(['email' => 'subscription-reason@example.com']);
    adminPlansTestSubscription($user, 'standard');

    $this->actingAs($admin, 'admin')
        ->post(route('admin.subscriptions.activate', $user), [
            'plan' => 'start',
            'period' => 'monthly',
            'reason' => '',
        ])
        ->assertSessionHasErrors('reason');

    $this->actingAs($admin, 'admin')
        ->post(route('admin.subscriptions.revoke', $user), [
            'reason' => '',
        ])
        ->assertSessionHasErrors('reason');
});

test('an administrator can assign a plan to a user without a subscription', function () {
    $admin = adminPlansTestAdmin();
    $user = User::factory()->create(['email' => 'no-subscription@example.com']);

    $this->actingAs($admin, 'admin')
        ->get(route('admin.subscriptions.show', $user))
        ->assertOk()
        ->assertSee(__('mypolka.admin.subscriptions.noSubscription'));

    $this->actingAs($admin, 'admin')
        ->post(route('admin.subscriptions.activate', $user), [
            'plan' => 'start',
            'period' => 'monthly',
            'reason' => 'Ручная выдача тарифа',
        ])
        ->assertRedirect(route('admin.subscriptions.show', $user));

    $subscription = Subscription::query()->where('user_id', $user->id)->first();

    expect($subscription)->not->toBeNull()
        ->and($subscription->plan->code)->toBe('start')
        ->and($subscription->source)->toBe('manual')
        ->and(AdminAuditLog::query()->where('action', 'admin.subscriptions.activate')->count())->toBe(1);
});
