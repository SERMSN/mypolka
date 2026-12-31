<?php

namespace App\Services\Ozon;

use App\Jobs\RunOzonSync;
use App\Models\Seller;
use App\Models\SyncRun;
use App\Services\Cabinet\CabinetReadCache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Creates a queued sync run and prevents parallel syncs for one store.
 */
class OzonSyncDispatcher
{
    public function __construct(private readonly CabinetReadCache $cache) {}

    public function dispatch(Seller $store, string $type = 'catalog', string $mode = 'manual'): ?SyncRun
    {
        if ($store->marketplace !== 'ozon' || $store->data_source !== 'ozon') {
            throw new OzonApiException(0, __('mypolka.stores.syncCatalog.unsupported'));
        }

        if ($store->connection_status !== 'connected') {
            throw new OzonApiException(0, __('mypolka.stores.syncCatalog.connectFirst'));
        }

        if (blank($store->client_id) || blank($store->api_key)) {
            throw new OzonApiException(0, __('mypolka.stores.connection.missingCredentials'));
        }

        if (! config('ozon.sync.types.'.$type.'.enabled', false)) {
            throw new OzonApiException(0, __('mypolka.sync.unsupportedType', ['type' => $type]));
        }

        if (! in_array($mode, ['manual', 'initial', 'incremental', 'reconciliation'], true)) {
            throw new OzonApiException(0, __('mypolka.sync.unsupportedMode', ['mode' => $mode]));
        }

        $run = DB::transaction(function () use ($store, $type, $mode): ?SyncRun {
            $locked = Seller::query()->whereKey($store->getKey())->lockForUpdate()->first();

            if ($locked === null
                || $locked->marketplace !== 'ozon'
                || $locked->data_source !== 'ozon') {
                return null;
            }

            if (SyncRun::query()->where('seller_id', $store->getKey())->active()->exists()) {
                return null;
            }

            return SyncRun::query()->create([
                'seller_id' => $store->getKey(),
                'marketplace' => 'ozon',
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
            RunOzonSync::dispatch($run->getKey());
        } catch (Throwable $exception) {
            $run->forceFill([
                'status' => SyncRun::STATUS_FAILED,
                'error' => __('mypolka.sync.queueFailed'),
                'finished_at' => now(),
            ])->save();

            $this->cache->invalidateStore($store->getKey());
            report($exception);

            throw new OzonApiException(0, __('mypolka.sync.queueFailed'));
        }

        return $run;
    }
}
