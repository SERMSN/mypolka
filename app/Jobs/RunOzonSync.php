<?php

namespace App\Jobs;

use App\Models\SyncRun;
use App\Services\Ozon\OzonSyncRunner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

class RunOzonSync implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries;

    public int $timeout;

    public function __construct(public readonly int $syncRunId)
    {
        $this->tries = max(1, (int) config('ozon.sync.retry.max_attempts', 3));
        $this->timeout = max(60, (int) config('ozon.sync.timeout', 900));
    }

    public function handle(OzonSyncRunner $runner): void
    {
        $run = SyncRun::query()->find($this->syncRunId);

        if ($run === null || ! $run->isActive()) {
            return;
        }

        $lock = Cache::lock('ozon:sync:store:'.$run->seller_id, $this->timeout + 60);

        if (! $lock->get()) {
            $this->release(60);

            return;
        }

        try {
            $result = $runner->run($run, $this->attempts(), $this->tries);

            if ($result['retry']) {
                $this->release($result['delay']);

                return;
            }

            if ($result['failed']) {
                $this->fail($result['exception'] ?? new RuntimeException(__('mypolka.sync.unknownError')));
            }
        } finally {
            $lock->release();
        }
    }

    public function failed(?Throwable $exception): void
    {
        app(OzonSyncRunner::class)->fail($this->syncRunId, $exception);
    }
}
