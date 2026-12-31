<?php

namespace App\Console\Commands;

use App\Models\Seller;
use App\Models\User;
use App\Services\DemoDataService;
use Illuminate\Console\Command;

class AppendDemoOrders extends Command
{
    protected $signature = 'demo:append-orders
        {--min=100 : Minimum number of orders to add per store}
        {--max=500 : Maximum number of orders to add per store}';

    protected $description = 'Append randomized demo orders, dated up to today, to demo-source stores only';

    public function handle(DemoDataService $demoData): int
    {
        $min = (int) $this->option('min');
        $max = (int) $this->option('max');

        if ($min < 1 || $max < $min) {
            $this->error('Use --min >= 1 and --max >= --min.');

            return self::FAILURE;
        }

        $stores = Seller::query()->where('data_source', 'demo')->with('user')->orderBy('id')->get();

        if ($stores->isEmpty()) {
            $this->warn('No demo stores found.');

            return self::SUCCESS;
        }

        $this->info(sprintf('Accounts: %d; stores: %d.', User::query()->count(), $stores->count()));

        $counts = range($min, $max);
        shuffle($counts);
        $total = 0;

        foreach ($stores as $index => $store) {
            $count = $counts[$index % count($counts)];
            $before = $store->orders()->count();
            $added = $demoData->appendOrdersForSeller($store, $count);
            $total += $added;

            $this->info(sprintf(
                'Store #%d %s (%s): +%d orders (%d -> %d).',
                $store->id,
                $store->store_name,
                $store->user?->email ?? 'n/a',
                $added,
                $before,
                $before + $added,
            ));
        }

        $this->info(sprintf('Added %d orders across %d stores.', $total, $stores->count()));

        return self::SUCCESS;
    }
}
