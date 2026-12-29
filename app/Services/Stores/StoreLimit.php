<?php

namespace App\Services\Stores;

use App\Models\User;
use App\Services\Subscriptions\SubscriptionService;

/**
 * Central place for per-account store and marketplace limits.
 */
class StoreLimit
{
    public function __construct(private readonly SubscriptionService $subscriptions) {}

    public function limitFor(User $user): ?int
    {
        if ($user->store_limit !== null) {
            return max(0, (int) $user->store_limit);
        }

        $plan = $this->subscriptions->current($user)?->plan;

        if ($plan !== null) {
            return max(0, (int) $plan->max_stores);
        }

        $limit = config('stores.default_limit');

        return $limit === null ? null : max(0, (int) $limit);
    }

    public function marketplaceLimitFor(User $user): ?int
    {
        $plan = $this->subscriptions->current($user)?->plan;

        return $plan === null ? null : max(0, (int) $plan->max_marketplaces);
    }

    public function marketplaceCount(User $user): int
    {
        return $user->stores()
            ->whereNotNull('marketplace')
            ->distinct()
            ->count('marketplace');
    }

    public function canCreate(User $user, ?string $marketplace = null): bool
    {
        $limit = $this->limitFor($user);

        if ($limit !== null && $user->stores()->count() >= $limit) {
            return false;
        }

        return $marketplace === null || $this->canUseMarketplace($user, $marketplace);
    }

    public function canUseMarketplace(User $user, string $marketplace): bool
    {
        if (! config('marketplaces.'.$marketplace)) {
            return false;
        }

        $limit = $this->marketplaceLimitFor($user);

        if ($limit === null) {
            return true;
        }

        if ($user->stores()->where('marketplace', $marketplace)->exists()) {
            return true;
        }

        return $this->marketplaceCount($user) < $limit;
    }

    public function remaining(User $user): ?int
    {
        $limit = $this->limitFor($user);

        return $limit === null ? null : max(0, $limit - $user->stores()->count());
    }

    public function remainingMarketplaces(User $user): ?int
    {
        $limit = $this->marketplaceLimitFor($user);

        return $limit === null ? null : max(0, $limit - $this->marketplaceCount($user));
    }

    /**
     * @return list<string>
     */
    public function availableMarketplaces(User $user): array
    {
        $keys = array_keys(config('marketplaces', []));
        $limit = $this->marketplaceLimitFor($user);

        if ($limit === null) {
            return $keys;
        }

        $used = $user->stores()
            ->whereNotNull('marketplace')
            ->pluck('marketplace')
            ->unique()
            ->all();

        if (count($used) >= $limit) {
            return array_values(array_intersect($keys, $used));
        }

        return $keys;
    }
}
