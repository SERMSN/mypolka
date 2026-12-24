<?php

namespace App\Console\Commands;

use App\Models\Seller;
use App\Services\Ozon\OzonApiException;
use App\Services\Ozon\OzonCatalogSyncService;
use Illuminate\Console\Command;

class SyncOzonCatalog extends Command
{
    protected $signature = 'ozon:sync-catalog
        {store? : Seller ID. Omit it to sync all connected Ozon stores.}';

    protected $description = 'Synchronize Ozon product catalogs into the local products table';

    public function handle(OzonCatalogSyncService $sync): int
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
                ->where('marketplace', 'ozon')
                ->where('data_source', 'ozon')
                ->where('connection_status', 'connected')
                ->orderBy('id')
                ->get();
        }

        if ($stores->isEmpty()) {
            $this->warn('No connected Ozon stores found.');

            return self::FAILURE;
        }

        $failed = false;

        foreach ($stores as $store) {
            try {
                $result = $sync->sync($store);
                $this->info(sprintf(
                    '[%d] %s: %d products synced.',
                    $store->id,
                    $store->store_name,
                    $result['products'],
                ));
            } catch (OzonApiException $exception) {
                $failed = true;
                $this->error(sprintf(
                    '[%d] %s: %s',
                    $store->id,
                    $store->store_name,
                    $exception->getMessage() ?: 'catalog sync failed',
                ));
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
