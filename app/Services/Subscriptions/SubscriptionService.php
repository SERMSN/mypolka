<?php

namespace App\Services\Subscriptions;

use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Cabinet\CabinetReadCache;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Subscription lifecycle: trial start, plan activation, extension and status.
 */
class SubscriptionService
{
    public function __construct(private readonly CabinetReadCache $cache) {}

    public const STATUS_TRIAL = 'trial';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_NONE = 'none';

    public const PERIOD_TRIAL = 'trial';

    public const PERIOD_MONTHLY = 'monthly';

    public const PERIOD_ANNUAL = 'annual';

    public function current(User $user): ?Subscription
    {
        return $user->subscription()->with('plan')->first();
    }

    public function startTrial(User $user): Subscription
    {
        $plan = $this->planByCode('trial');
        $days = max(1, (int) config('subscription.trial_days', 14));
        $now = now();

        return $this->saveSubscription(
            $user,
            $plan,
            self::PERIOD_TRIAL,
            $now,
            $now->copy()->addDays($days),
            'registration',
        );
    }

    public function activate(User $user, SubscriptionPlan $plan, string $period): Subscription
    {
        $period = $this->paidPeriod($period);
        $now = now();

        return $this->saveSubscription(
            $user,
            $plan,
            $period,
            $now,
            $this->periodEnd($now, $period),
            'manual',
        );
    }

    public function extend(User $user, SubscriptionPlan $plan, string $period): Subscription
    {
        $period = $this->paidPeriod($period);
        $current = $this->current($user);

        if (
            $current === null
            || $current->plan_id !== $plan->id
            || $current->ends_at->isPast()
        ) {
            return $this->activate($user, $plan, $period);
        }

        $base = $current->ends_at->copy();

        $current->forceFill([
            'period' => $period,
            'source' => 'manual',
            'ends_at' => $this->periodEnd($base, $period),
        ])->save();

        $this->cache->invalidateUser($user);

        return $current->load('plan');
    }

    public function status(User $user): string
    {
        $subscription = $this->current($user);

        if ($subscription === null) {
            return self::STATUS_NONE;
        }

        if ($subscription->ends_at->isPast()) {
            return self::STATUS_EXPIRED;
        }

        return $subscription->period === self::PERIOD_TRIAL
            ? self::STATUS_TRIAL
            : self::STATUS_ACTIVE;
    }

    public function daysRemaining(User $user): int
    {
        $subscription = $this->current($user);

        if ($subscription === null || $subscription->ends_at->isPast()) {
            return 0;
        }

        $seconds = now()->diffInSeconds($subscription->ends_at, false);

        return max(0, (int) ceil($seconds / 86400));
    }

    public function isExpired(User $user): bool
    {
        return $this->status($user) === self::STATUS_EXPIRED;
    }

    /**
     * Trial and unlimited plans return null. Expired accounts fall back to
     * the configured teaser product count.
     */
    public function productLimit(User $user): ?int
    {
        if ($this->isExpired($user)) {
            return max(0, (int) config('subscription.expired_visible_products', 2));
        }

        return $this->current($user)?->plan?->max_products;
    }

    /**
     * Give every account without a subscription the configured existing-account
     * plan for its initial period.
     */
    public function backfillExistingAccounts(): int
    {
        $plan = $this->planByCode((string) config('subscription.existing_account_plan', 'standard'));
        $months = max(1, (int) config('subscription.existing_account_months', 1));
        $now = now();
        $created = 0;

        User::query()
            ->whereDoesntHave('subscription')
            ->orderBy('id')
            ->each(function (User $user) use ($plan, $months, $now, &$created): void {
                Subscription::query()->create([
                    'user_id' => $user->id,
                    'plan_id' => $plan->id,
                    'period' => self::PERIOD_MONTHLY,
                    'source' => 'existing_account',
                    'starts_at' => $now,
                    'ends_at' => $now->copy()->addMonths($months),
                ]);

                $this->cache->invalidateUser($user);
                $created++;
            });

        return $created;
    }

    /**
     * @return array{code: string, name: mixed, price_monthly: string, max_stores: int, max_marketplaces: int, max_products: int|null}
     */
    public function planSummary(User $user): array
    {
        $subscription = $this->current($user);
        $plan = $subscription?->plan;

        if ($plan === null) {
            return [
                'code' => self::STATUS_NONE,
                'name' => null,
                'price_monthly' => '0.00',
                'max_stores' => 0,
                'max_marketplaces' => 0,
                'max_products' => 0,
            ];
        }

        return [
            'code' => $plan->code,
            'name' => $plan->name,
            'price_monthly' => (string) $plan->price_monthly,
            'max_stores' => $plan->max_stores,
            'max_marketplaces' => $plan->max_marketplaces,
            'max_products' => $plan->max_products,
        ];
    }

    private function saveSubscription(
        User $user,
        SubscriptionPlan $plan,
        string $period,
        CarbonInterface $startsAt,
        CarbonInterface $endsAt,
        string $source,
    ): Subscription {
        $subscription = Subscription::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'plan_id' => $plan->id,
                'period' => $period,
                'source' => $source,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
            ],
        )->load('plan');

        $this->cache->invalidateUser($user);

        return $subscription;
    }

    private function planByCode(string $code): SubscriptionPlan
    {
        return SubscriptionPlan::query()->where('code', $code)->firstOrFail();
    }

    private function paidPeriod(string $period): string
    {
        if (! in_array($period, [self::PERIOD_MONTHLY, self::PERIOD_ANNUAL], true)) {
            throw new InvalidArgumentException('Unsupported subscription period.');
        }

        return $period;
    }

    private function periodEnd(CarbonInterface $base, string $period): CarbonInterface
    {
        return $period === self::PERIOD_ANNUAL
            ? $base->copy()->addYear()
            : $base->copy()->addMonth();
    }
}
