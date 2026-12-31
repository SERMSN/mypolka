<?php

namespace App\Services\Cache;

use App\Models\Seller;
use App\Services\Cabinet\CabinetReadCache;
use Illuminate\Redis\Connections\PhpRedisConnection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * Inspects and clears the application cache store.
 *
 * The cache store uses its own Redis database, so flushing it does not touch
 * sessions, queues or cache locks. That isolation is important for the admin
 * "hard reset" action.
 */
class CacheUsageService
{
    public function __construct(
        private readonly CacheKeyClassifier $classifier,
        private readonly CabinetReadCache $readCache,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $driver = (string) config('cache.default');
        $connectionName = (string) (config('cache.stores.'.$driver.'.connection') ?? 'cache');
        $snapshot = [
            'available' => false,
            'driver' => $driver,
            'connection' => $connectionName,
            'database' => config('database.redis.'.$connectionName.'.database'),
            'prefix' => (string) config('cache.prefix'),
            'error' => null,
            'total' => ['keys' => 0, 'bytes' => 0],
            'types' => [],
            'stores' => [],
            'system' => ['keys' => 0, 'bytes' => 0],
        ];
        $redis = $this->redisConnection();

        if ($redis === null) {
            $snapshot['stores'] = $this->storeRows([], 0);

            return $snapshot;
        }

        try {
            $cachePrefix = (string) Cache::store()->getPrefix();
            $connectionPrefix = (string) config('database.redis.options.prefix', '');
            $fullPrefix = $connectionPrefix.$cachePrefix;
            $entries = [];
            $types = [];
            $totalBytes = 0;
            $totalKeys = 0;

            foreach ($this->scanKeys($redis) as $rawKey) {
                $bytes = $this->memoryUsage($redis, $rawKey);
                $logicalKey = str_starts_with($rawKey, $fullPrefix)
                    ? substr($rawKey, strlen($fullPrefix))
                    : $rawKey;
                $meta = $this->classifier->classify($logicalKey);
                $entries[] = [
                    'key' => $logicalKey,
                    'bytes' => $bytes,
                    'kind' => $meta['kind'],
                    'store_ids' => $meta['store_ids'],
                ];
                $types[$meta['kind']]['keys'] = ($types[$meta['kind']]['keys'] ?? 0) + 1;
                $types[$meta['kind']]['bytes'] = ($types[$meta['kind']]['bytes'] ?? 0) + $bytes;
                $totalBytes += $bytes;
                $totalKeys++;
            }

            $typeRows = [];

            foreach ($types as $kind => $stats) {
                $typeRows[] = [
                    'kind' => $kind,
                    'label' => __('mypolka.admin.cache.types.'.$kind),
                    'keys' => $stats['keys'],
                    'bytes' => $stats['bytes'],
                    'percent' => $totalBytes > 0 ? round($stats['bytes'] / $totalBytes * 100, 1) : 0.0,
                ];
            }

            usort($typeRows, fn (array $left, array $right): int => $right['bytes'] <=> $left['bytes']);
            $system = ['keys' => 0, 'bytes' => 0];

            foreach ($entries as $entry) {
                if ($entry['store_ids'] === []) {
                    $system['keys']++;
                    $system['bytes'] += $entry['bytes'];
                }
            }

            $snapshot['available'] = true;
            $snapshot['database'] = config('database.redis.'.$connectionName.'.database');
            $snapshot['prefix'] = $cachePrefix;
            $snapshot['total'] = ['keys' => $totalKeys, 'bytes' => $totalBytes];
            $snapshot['types'] = $typeRows;
            $snapshot['stores'] = $this->storeRows($entries, $totalBytes);
            $snapshot['system'] = $system;
        } catch (Throwable $exception) {
            $snapshot['error'] = $exception->getMessage();
            $snapshot['stores'] = $this->storeRows([], 0);
        }

        return $snapshot;
    }

    public function flush(): bool
    {
        return Cache::flush();
    }

    /**
     * @return array{keys: int, bytes: int}
     */
    public function clearStore(int $storeId): array
    {
        $deletedKeys = 0;
        $deletedBytes = 0;
        $redis = $this->redisConnection();

        if ($redis !== null) {
            try {
                $cachePrefix = (string) Cache::store()->getPrefix();
                $connectionPrefix = (string) config('database.redis.options.prefix', '');
                $fullPrefix = $connectionPrefix.$cachePrefix;

                foreach ($this->scanKeys($redis) as $rawKey) {
                    $logicalKey = str_starts_with($rawKey, $fullPrefix)
                        ? substr($rawKey, strlen($fullPrefix))
                        : $rawKey;
                    $meta = $this->classifier->classify($logicalKey);

                    if (! in_array($storeId, $meta['store_ids'], true)) {
                        continue;
                    }

                    $deletedBytes += $this->memoryUsage($redis, $rawKey);
                    $redis->executeRaw(['DEL', $rawKey]);
                    $deletedKeys++;
                }
            } catch (Throwable) {
                // Fall back to the version invalidation below.
            }
        }

        $this->readCache->invalidateStore($storeId);

        return ['keys' => $deletedKeys, 'bytes' => $deletedBytes];
    }

    /**
     * @param  list<array{key: string, bytes: int, kind: string, store_ids: list<int>}>  $entries
     * @return list<array<string, mixed>>
     */
    private function storeRows(array $entries, int $totalBytes): array
    {
        return Seller::query()
            ->with('user:id,name,email')
            ->orderBy('id')
            ->get()
            ->map(function (Seller $store) use ($entries, $totalBytes): array {
                $storeEntries = array_values(array_filter(
                    $entries,
                    fn (array $entry): bool => in_array($store->id, $entry['store_ids'], true),
                ));
                $bytes = array_sum(array_column($storeEntries, 'bytes'));

                return [
                    'id' => $store->id,
                    'name' => $store->store_name,
                    'owner' => $store->user?->name,
                    'email' => $store->user?->email,
                    'marketplace' => $store->marketplaceLabel(),
                    'keys' => count($storeEntries),
                    'shared_keys' => count(array_filter(
                        $storeEntries,
                        fn (array $entry): bool => count($entry['store_ids']) > 1,
                    )),
                    'bytes' => $bytes,
                    'percent' => $totalBytes > 0 ? round($bytes / $totalBytes * 100, 1) : 0.0,
                ];
            })
            ->sortByDesc('bytes')
            ->values()
            ->all();
    }

    private function redisConnection(): ?PhpRedisConnection
    {
        $driver = (string) config('cache.default');
        $store = config('cache.stores.'.$driver);

        if (! is_array($store) || ($store['driver'] ?? null) !== 'redis') {
            return null;
        }

        $connection = (string) ($store['connection'] ?? 'cache');

        try {
            $redis = Redis::connection($connection);
        } catch (Throwable) {
            return null;
        }

        return $redis instanceof PhpRedisConnection ? $redis : null;
    }

    /**
     * @return list<string>
     */
    private function scanKeys(PhpRedisConnection $redis): array
    {
        $keys = [];
        $cursor = null;

        do {
            $result = $redis->scan($cursor, ['match' => '*', 'count' => 500]);

            if ($result === false) {
                break;
            }

            [$cursor, $batch] = $result;

            if (is_array($batch)) {
                array_push($keys, ...$batch);
            }
        } while ((int) $cursor !== 0);

        return array_values(array_unique($keys));
    }

    private function memoryUsage(PhpRedisConnection $redis, string $key): int
    {
        $bytes = $redis->executeRaw(['MEMORY', 'USAGE', $key]);

        return is_numeric($bytes) ? max(0, (int) $bytes) : 0;
    }
}
