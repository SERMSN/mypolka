<?php

namespace App\Services\Stores;

use App\Models\User;

/**
 * Central place for per-account store limits.
 *
 * The subscription layer can set users.store_limit later, or this service can
 * be replaced with a plan-aware implementation without touching controllers.
 */
class StoreLimit
{
    public function limitFor(User $user): ?int
    {
        if ($user->store_limit !== null) {
            return max(0, (int) $user->store_limit);
        }

        $limit = config('stores.default_limit');

        return $limit === null ? null : max(0, (int) $limit);
    }

    public function canCreate(User $user): bool
    {
        $limit = $this->limitFor($user);

        return $limit === null || $user->stores()->count() < $limit;
    }

    public function remaining(User $user): ?int
    {
        $limit = $this->limitFor($user);

        return $limit === null ? null : max(0, $limit - $user->stores()->count());
    }
}
