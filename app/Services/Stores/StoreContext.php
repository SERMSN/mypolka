<?php

namespace App\Services\Stores;

use App\Models\Seller;
use App\Models\User;
use InvalidArgumentException;

/**
 * Resolves which of the user's stores owns the current cabinet request.
 */
class StoreContext
{
    private const SESSION_KEY = 'mypolka.active_store_id';

    public const ALL_STORES = 'all';

    public function current(User $user): ?Seller
    {
        $selected = $this->selectedValue();

        if ($selected === self::ALL_STORES) {
            return null;
        }

        if ($selected !== null) {
            $store = $user->stores()->whereKey($selected)->first();

            if ($store !== null) {
                return $store;
            }
        }

        return $user->stores()->orderBy('id')->first();
    }

    public function isAll(User $user): bool
    {
        return $this->selectedValue() === self::ALL_STORES && $user->stores()->exists();
    }

    public function activate(User $user, Seller $store): void
    {
        if ($store->user_id !== $user->id) {
            throw new InvalidArgumentException('The store does not belong to this account.');
        }

        $this->write($store->id);
    }

    public function activateAll(User $user): void
    {
        if (! $user->stores()->exists()) {
            throw new InvalidArgumentException('The account has no store.');
        }

        $this->write(self::ALL_STORES);
    }

    public function aggregate(User $user): Seller
    {
        $storeIds = $user->stores()->orderBy('id')->pluck('id')->all();

        if ($storeIds === []) {
            throw new InvalidArgumentException('The account has no store.');
        }

        $dataSources = $user->stores()->pluck('data_source')->unique()->values();
        $hasNonDemoSource = $dataSources->contains(fn ($source): bool => $source !== 'demo');
        $dataSource = $dataSources->contains('ozon')
            ? 'ozon'
            : ($dataSources->contains('wb')
                ? 'wb'
                : ($hasNonDemoSource ? 'none' : 'demo'));

        $store = new Seller([
            'user_id' => $user->id,
            'store_name' => __('mypolka.stores.all_stores'),
            'marketplace' => null,
            'data_source' => $dataSource,
        ]);
        // Negative ids cannot collide with persisted stores, and keep per-user
        // service caches isolated when a synthetic aggregate scope is reused.
        $store->setAttribute('id', -$user->id);
        $store->setAggregateStoreIds($storeIds);

        return $store;
    }

    public function clear(): void
    {
        $this->write(null);
    }

    private function selectedValue(): int|string|null
    {
        try {
            $value = session(self::SESSION_KEY);
        } catch (\Throwable) {
            return null;
        }

        if ($value === self::ALL_STORES) {
            return self::ALL_STORES;
        }

        return $value ? (int) $value : null;
    }

    private function write(int|string|null $value): void
    {
        try {
            if ($value !== null) {
                session([self::SESSION_KEY => $value]);
            } else {
                session()->forget(self::SESSION_KEY);
            }
        } catch (\Throwable) {
            // Store switching is best-effort outside an HTTP session.
        }
    }
}
