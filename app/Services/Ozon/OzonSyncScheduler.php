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

                $mode = $hasSuccessfulRun ? $this->incrementalMode($store, $type) : 'initial';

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

    private function incrementalMode(Seller $store, string $type): string
    {
        $frequency = max(0, (int) config('ozon.sync.reconciliation_frequency_minutes', 0));

        if ($frequency === 0 || ! $this->reconciliationDue($store, $type, $frequency)) {
            return 'incremental';
        }

        return 'reconciliation';
    }

    private function reconciliationDue(Seller $store, string $type, int $frequency): bool
    {
        $lastReconciliation = SyncRun::query()
            ->where('seller_id', $store->getKey())
            ->where('type', $type)
            ->where('mode', 'reconciliation')
            ->where('status', SyncRun::STATUS_SUCCESS)
            ->orderByDesc('finished_at')
            ->orderByDesc('id')
            ->first();

        if ($lastReconciliation !== null) {
            $finishedAt = $lastReconciliation->finished_at ?? $lastReconciliation->created_at;

            return $finishedAt === null
                || $finishedAt->lte(now()->subMinutes($frequency));
        }

        $firstSuccess = SyncRun::query()
            ->where('seller_id', $store->getKey())
            ->where('type', $type)
            ->where('status', SyncRun::STATUS_SUCCESS)
            ->orderBy('finished_at')
            ->orderBy('id')
            ->first();

        $startedAt = $firstSuccess?->finished_at ?? $firstSuccess?->created_at;

        return $startedAt !== null && $startedAt->lte(now()->subMinutes($frequency));
    }
}
