<?php

namespace App\Jobs;

use App\Models\SyncRun;
use App\Services\Wb\WbSyncRunner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

class RunWbSync implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries;

    public int $timeout;

    public function __construct(public readonly int $syncRunId)
    {
        $this->tries = max(1, (int) config('wb.sync.retry.max_attempts', 3));
        $this->timeout = max(60, (int) config('wb.sync.timeout', 900));
    }

    public function handle(WbSyncRunner $runner): void
    {
        $run = SyncRun::query()->find($this->syncRunId);

        if ($run === null || ! $run->isActive()) {
            return;
        }

        $lock = Cache::lock('wb:sync:store:'.$run->seller_id, $this->timeout + 60);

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
        app(WbSyncRunner::class)->fail($this->syncRunId, $exception);
    }
}
