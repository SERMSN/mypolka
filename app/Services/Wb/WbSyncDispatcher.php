<?php

namespace App\Services\Wb;

use App\Jobs\RunWbSync;
use App\Models\Seller;
use App\Models\SyncRun;
use App\Services\Cabinet\CabinetReadCache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Creates a queued Wildberries sync run and prevents parallel syncs per store.
 */
class WbSyncDispatcher
{
    public function __construct(private readonly CabinetReadCache $cache) {}

    public function dispatch(Seller $store, string $type = 'catalog', string $mode = 'manual'): ?SyncRun
    {
        if ($store->marketplace !== 'wildberries' || $store->data_source !== 'wb') {
            throw new WbApiException(0, __('mypolka.stores.syncCatalog.unsupported'));
        }

        if ($store->connection_status !== 'connected') {
            throw new WbApiException(0, __('mypolka.stores.syncCatalog.connectFirst'));
        }

        if (blank($store->api_key)) {
            throw new WbApiException(0, __('mypolka.stores.connection.missingCredentials'));
        }

        if (! config('wb.sync.types.'.$type.'.enabled', false)) {
            throw new WbApiException(0, __('mypolka.sync.unsupportedType', ['type' => $type]));
        }

        if (! in_array($mode, ['manual', 'initial', 'incremental', 'reconciliation'], true)) {
            throw new WbApiException(0, __('mypolka.sync.unsupportedMode', ['mode' => $mode]));
        }

        $run = DB::transaction(function () use ($store, $type, $mode): ?SyncRun {
            $locked = Seller::query()->whereKey($store->getKey())->lockForUpdate()->first();

            if ($locked === null
                || $locked->marketplace !== 'wildberries'
                || $locked->data_source !== 'wb') {
                return null;
            }

            if (SyncRun::query()->where('seller_id', $store->getKey())->active()->exists()) {
                return null;
            }

            return SyncRun::query()->create([
                'seller_id' => $store->getKey(),
                'marketplace' => 'wildberries',
                'type' => $type,
                'mode' => $mode,
                'status' => SyncRun::STATUS_QUEUED,
                'records' => 0,
            ]);
        });

        if ($run === null) {
            return null;
        }

        try {
            RunWbSync::dispatch($run->getKey());
        } catch (Throwable $exception) {
            $run->forceFill([
                'status' => SyncRun::STATUS_FAILED,
                'error' => __('mypolka.sync.queueFailed'),
                'finished_at' => now(),
            ])->save();

            $this->cache->invalidateStore($store->getKey());
            report($exception);

            throw new WbApiException(0, __('mypolka.sync.queueFailed'));
        }

        return $run;
    }
}
