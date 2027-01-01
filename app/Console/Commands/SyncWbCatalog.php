<?php

namespace App\Console\Commands;

use App\Models\Seller;
use App\Services\Wb\WbApiException;
use App\Services\Wb\WbSyncDispatcher;
use Illuminate\Console\Command;

class SyncWbCatalog extends Command
{
    protected $signature = 'wb:sync-catalog
        {store? : Seller ID. Omit it to sync all connected Wildberries stores.}';

    protected $description = 'Queue Wildberries product catalog synchronization';

    public function handle(WbSyncDispatcher $dispatcher): int
    {
        $storeId = $this->argument('store');

        if ($storeId !== null) {
            $store = Seller::query()->find((int) $storeId);

            if ($store === null) {
                $this->error('Store not found.');

                return self::FAILURE;
            }

            $stores = collect([$store]);
        } else {
            $stores = Seller::query()
                ->where('marketplace', 'wildberries')
                ->where('data_source', 'wb')
                ->where('connection_status', 'connected')
                ->orderBy('id')
                ->get();
        }

        if ($stores->isEmpty()) {
            $this->warn('No connected Wildberries stores found.');

            return self::FAILURE;
        }

        $queued = 0;
        $failed = 0;

        foreach ($stores as $store) {
            try {
                $run = $dispatcher->dispatch($store, 'catalog', 'manual');

                if ($run === null) {
                    $this->warn(sprintf(
                        '[%d] %s: catalog sync is already in progress.',
                        $store->id,
                        $store->store_name,
                    ));

                    continue;
                }

                $queued++;
                $this->info(sprintf(
                    '[%d] %s: catalog sync queued (run #%d).',
                    $store->id,
                    $store->store_name,
                    $run->id,
                ));
            } catch (WbApiException $exception) {
                $failed++;
                $this->error(sprintf(
                    '[%d] %s: %s',
                    $store->id,
                    $store->store_name,
                    $exception->getMessage() ?: 'catalog sync failed',
                ));
            }
        }

        if ($queued === 0 && $failed > 0) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
