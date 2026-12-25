<?php

namespace App\Console\Commands;

use App\Services\Ozon\OzonSyncScheduler;
use Illuminate\Console\Command;

class OzonSyncDispatch extends Command
{
    protected $signature = 'ozon:sync-dispatch';

    protected $description = 'Dispatch due Ozon sync runs for connected stores';

    public function handle(OzonSyncScheduler $scheduler): int
    {
        $count = $scheduler->dispatchDue();

        $this->info(sprintf('Dispatched %d Ozon sync run(s).', $count));

        return self::SUCCESS;
    }
}
