<?php

namespace App\Console\Commands;

use App\Services\Wb\WbSyncScheduler;
use Illuminate\Console\Command;

class WbSyncDispatch extends Command
{
    protected $signature = 'wb:sync-dispatch';

    protected $description = 'Dispatch due Wildberries sync runs for connected stores';

    public function handle(WbSyncScheduler $scheduler): int
    {
        $count = $scheduler->dispatchDue();

        $this->info(sprintf('Dispatched %d Wildberries sync run(s).', $count));

        return self::SUCCESS;
    }
}
