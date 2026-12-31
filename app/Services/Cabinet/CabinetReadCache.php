<?php

namespace App\Services\Cabinet;

use App\Models\Seller;
use App\Models\User;
use App\Support\Cabinet\CabinetPeriod;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Persistent cache for the seller read models.
 *
 * Cache keys include the data version of every store in the seller scope.
 * Mutations invalidate only the affected store versions; old entries expire
 * naturally through their TTL.
 */
class CabinetReadCache
{
    private const KEY_PREFIX = 'cabinet:read:v1';

    /**
     * @param  Closure(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    public function rememberOverview(
        Seller $seller,
        CabinetPeriod $period,
        ?string $marketplace,
        Closure $callback,
    ): array {
        return $this->remember('overview', $seller, $period, $marketplace, $callback);
    }

    /**
     * @param  Closure(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    public function rememberCounters(
        Seller $seller,
        CabinetPeriod $period,
        ?string $marketplace,
        Closure $callback,
    ): array {
        return $this->remember('counters', $seller, $period, $marketplace, $callback);
    }

    /**
     * @param  Closure(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    public function rememberOverviewPart(
        string $part,
        Seller $seller,
        CabinetPeriod $period,
        ?string $marketplace,
        Closure $callback,
    ): array {
        return $this->remember('overview_'.$part, $seller, $period, $marketplace, $callback);
    }

    /**
     * @param  Closure(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    public function rememberStockRows(
        Seller $seller,
        CabinetPeriod $period,
        ?string $marketplace,
        Closure $callback,
    ): array {
        $ttl = $this->analyticsTtl();

        if ($ttl <= 0) {
            return $callback();
        }

        $storeIds = $seller->dataStoreIds();
        sort($storeIds);

        $key = implode(':', [
            self::KEY_PREFIX,
            'analytics',
            'stock_rows',
            $seller->isAggregate() ? 'aggregate' : 'store',
            $storeIds === [] ? 'none' : implode('_', $storeIds),
            $this->storeVersions($storeIds),
            $period->value,
            $marketplace ?? 'all',
            str_replace('-', '_', app()->getLocale()),
            now()->toDateString(),
            $this->globalVersion(),
        ]);

        return $this->rememberLocked($key, $ttl, $callback);
    }

    /**
     * @param  Closure(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    public function rememberCurrentRows(
        string $type,
        Seller $seller,
        ?string $marketplace,
        Closure $callback,
    ): array {
        $ttl = $this->analyticsTtl();

        if ($ttl <= 0) {
            return $callback();
        }

        $storeIds = $seller->dataStoreIds();
        sort($storeIds);

        $key = implode(':', [
            self::KEY_PREFIX,
            'rows',
            $type,
            $seller->isAggregate() ? 'aggregate' : 'store',
            $storeIds === [] ? 'none' : implode('_', $storeIds),
            $this->storeVersions($storeIds),
            $marketplace ?? 'all',
            str_replace('-', '_', app()->getLocale()),
            now()->toDateString(),
            $this->globalVersion(),
        ]);

        return $this->rememberLocked($key, $ttl, $callback);
    }

    /**
     * Cache the unfiltered rows for one table page. Search, sorting and
     * pagination stay in the controller but no longer recompute the rows.
     *
     * @param  Closure(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    public function rememberPeriodRows(
        string $type,
        Seller $seller,
        CabinetPeriod $period,
        ?string $marketplace,
        Closure $callback,
        bool $sessionScoped = false,
    ): array {
        $ttl = $this->analyticsTtl();

        if ($ttl <= 0) {
            return $callback();
        }

        $storeIds = $seller->dataStoreIds();
        sort($storeIds);

        $parts = [
            self::KEY_PREFIX,
            'rows',
            $type,
            $seller->isAggregate() ? 'aggregate' : 'store',
            $storeIds === [] ? 'none' : implode('_', $storeIds),
            $this->storeVersions($storeIds),
            $period->value,
            $marketplace ?? 'all',
            str_replace('-', '_', app()->getLocale()),
            now()->toDateString(),
            $this->globalVersion(),
        ];

        if ($sessionScoped) {
            $parts[] = 'session_'.$this->sessionId();
        }

        return $this->rememberLocked(implode(':', $parts), $ttl, $callback);
    }

    /**
     * @param  Closure(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    public function rememberAggregate(
        Seller $seller,
        CarbonInterface $start,
        CarbonInterface $end,
        ?string $marketplace,
        Closure $callback,
    ): array {
        return $this->rememberAnalytics('aggregate', $seller, $start, $end, $marketplace, $callback);
    }

    /**
     * @param  Closure(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    public function rememberListingSales(
        Seller $seller,
        CarbonInterface $start,
        CarbonInterface $end,
        ?string $marketplace,
        Closure $callback,
    ): array {
        return $this->rememberAnalytics('sales', $seller, $start, $end, $marketplace, $callback);
    }

    public function invalidateStore(int $storeId): void
    {
        if ($storeId <= 0) {
            return;
        }

        Cache::forever($this->storeVersionKey($storeId), $this->newToken());
    }

    /**
     * @param  iterable<int|string>  $storeIds
     */
    public function invalidateStores(iterable $storeIds): void
    {
        $seen = [];

        foreach ($storeIds as $storeId) {
            $id = (int) $storeId;

            if ($id <= 0 || isset($seen[$id])) {
                continue;
            }

            $seen[$id] = true;
            $this->invalidateStore($id);
        }
    }

    public function invalidateSeller(Seller $seller): void
    {
        $this->invalidateStores($seller->dataStoreIds());
    }

    public function invalidateUser(User $user): void
    {
        $this->invalidateStores($user->stores()->pluck('id')->all());
    }

    public function invalidateAll(): void
    {
        Cache::forever($this->globalVersionKey(), $this->newToken());
    }

    /**
     * @param  Closure(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    private function remember(
        string $type,
        Seller $seller,
        CabinetPeriod $period,
        ?string $marketplace,
        Closure $callback,
    ): array {
        $ttl = $this->ttlSeconds($type);

        if ($ttl <= 0) {
            return $callback();
        }

        return $this->rememberLocked(
            $this->key($type, $seller, $period, $marketplace),
            $ttl,
            $callback,
        );
    }

    /**
     * @param  Closure(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    private function rememberAnalytics(
        string $type,
        Seller $seller,
        CarbonInterface $start,
        CarbonInterface $end,
        ?string $marketplace,
        Closure $callback,
    ): array {
        $ttl = $this->analyticsTtl();

        if ($ttl <= 0) {
            return $callback();
        }

        $storeIds = $seller->dataStoreIds();
        sort($storeIds);

        $key = implode(':', [
            self::KEY_PREFIX,
            'analytics',
            $type,
            $seller->isAggregate() ? 'aggregate' : 'store',
            $storeIds === [] ? 'none' : implode('_', $storeIds),
            $this->storeVersions($storeIds),
            $start->getTimestamp(),
            $end->getTimestamp(),
            $marketplace ?? 'all',
            $this->globalVersion(),
        ]);

        return $this->rememberLocked($key, $ttl, $callback);
    }

    private function key(
        string $type,
        Seller $seller,
        CabinetPeriod $period,
        ?string $marketplace,
    ): string {
        $storeIds = $seller->dataStoreIds();
        sort($storeIds);

        $parts = [
            self::KEY_PREFIX,
            $type,
            $seller->isAggregate() ? 'aggregate' : 'store',
            $storeIds === [] ? 'none' : implode('_', $storeIds),
            $this->storeVersions($storeIds),
            $period->value,
            $marketplace ?? 'all',
            str_replace('-', '_', app()->getLocale()),
            now()->toDateString(),
            $this->globalVersion(),
        ];

        // Demo replies and alert resolutions are stored in the session. Keep
        // those counters scoped to the session so they cannot leak between
        // two browser sessions of the same account.
        if ($type === 'counters' && $seller->data_source !== 'ozon') {
            $parts[] = 'session_'.$this->sessionId();
        }

        return implode(':', $parts);
    }

    /**
     * @param  list<int>  $storeIds
     */
    private function storeVersions(array $storeIds): string
    {
        if ($storeIds === []) {
            return 'none';
        }

        return implode('-', array_map(
            fn (int $storeId): string => $this->version($this->storeVersionKey($storeId)),
            $storeIds,
        ));
    }

    private function globalVersion(): string
    {
        return $this->version($this->globalVersionKey());
    }

    private function version(string $key): string
    {
        $value = Cache::get($key);

        if (! is_string($value) || $value === '') {
            $value = $this->newToken();
            Cache::forever($key, $value);
        }

        return $value;
    }

    /**
     * @param  Closure(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    private function rememberLocked(string $key, int $ttl, Closure $callback): array
    {
        $cached = Cache::get($key);

        if ($cached !== null) {
            return $cached;
        }

        if ($ttl <= 0) {
            return $callback();
        }

        $lock = Cache::lock('cabinet:read:lock:'.sha1($key), 60);

        try {
            return $lock->block(30, function () use ($key, $ttl, $callback): array {
                $cached = Cache::get($key);

                if ($cached !== null) {
                    return $cached;
                }

                $value = $callback();
                Cache::put($key, $value, $ttl);

                return $value;
            });
        } catch (LockTimeoutException) {
            return Cache::get($key) ?? $callback();
        }
    }

    private function ttlSeconds(string $type): int
    {
        $default = $type === 'counters' ? 120 : 300;

        if (! $this->cacheEnabled()) {
            return 0;
        }

        return max(0, (int) config(
            'cabinet.cache.'.$type.'_ttl',
            $default,
        ));
    }

    private function analyticsTtl(): int
    {
        if (! $this->cacheEnabled()) {
            return 0;
        }

        return max(0, (int) config('cabinet.cache.analytics_ttl', 300));
    }

    private function cacheEnabled(): bool
    {
        return (bool) config('cabinet.cache.enabled', true);
    }

    private function sessionId(): string
    {
        try {
            return (string) session()->getId();
        } catch (\Throwable) {
            return 'none';
        }
    }

    private function storeVersionKey(int $storeId): string
    {
        return self::KEY_PREFIX.':version:store:'.$storeId;
    }

    private function globalVersionKey(): string
    {
        return self::KEY_PREFIX.':version:global';
    }

    private function newToken(): string
    {
        return Str::lower(Str::random(12));
    }
}
