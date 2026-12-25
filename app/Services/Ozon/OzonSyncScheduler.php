<?php

namespace App\Services\Ozon;

use App\Models\Seller;
use App\Models\SyncRun;

/**
 * Dispatches the Ozon sync types whose configured interval has elapsed.
 */
class OzonSyncScheduler
{
    public function __construct(private readonly OzonSyncDispatcher $dispatcher) {}

    public function dispatchDue(): int
    {
        $dispatched = 0;
        $types = config('ozon.sync.types', []);

        $stores = Seller::query()
            ->where('marketplace', 'ozon')
            ->where('data_source', 'ozon')
            ->where('connection_status', 'connected')
            ->orderBy('id')
            ->get();

        foreach ($stores as $store) {
            if (SyncRun::query()->where('seller_id', $store->getKey())->active()->exists()) {
                continue;
            }

            foreach ($types as $type => $settings) {
                if (! ($settings['enabled'] ?? false)) {
                    continue;
                }

                if ($type === 'advertising' && ! $store->hasPerformanceCredentials()) {
                    continue;
                }

                $frequency = max(1, (int) ($settings['frequency_minutes'] ?? 1440));
                $last = SyncRun::query()
                    ->where('seller_id', $store->getKey())
                    ->where('type', $type)
                    ->latest('id')
                    ->first();

                if ($last !== null && $last->created_at !== null && $last->created_at->gt(now()->subMinutes($frequency))) {
                    continue;
                }

                $hasSuccessfulRun = SyncRun::query()
                    ->where('seller_id', $store->getKey())
                    ->where('type', $type)
                    ->where('status', SyncRun::STATUS_SUCCESS)
                    ->exists();

                $mode = $hasSuccessfulRun ? 'incremental' : 'initial';

                try {
                    if ($this->dispatcher->dispatch($store, $type, $mode) !== null) {
                        $dispatched++;
                    }
                } catch (OzonApiException $exception) {
                    report($exception);
                }
            }
        }

        return $dispatched;
    }
}
