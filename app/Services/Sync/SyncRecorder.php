<?php

namespace App\Services\Sync;

use App\Models\SyncError;
use App\Models\SyncRun;
use App\Support\Sync\SyncErrorCategory;
use Illuminate\Support\Str;
use Throwable;

/**
 * Persists progress and errors for one queued synchronisation run.
 */
class SyncRecorder
{
    private int $errors = 0;

    public function __construct(private readonly SyncRun $run) {}

    public function run(): SyncRun
    {
        return $this->run;
    }

    public function isReconciliation(): bool
    {
        return $this->run->mode === 'reconciliation';
    }

    public function start(): void
    {
        $attributes = ['status' => SyncRun::STATUS_RUNNING];

        if ($this->run->started_at === null) {
            $attributes['started_at'] = now();
        }

        $this->run->forceFill($attributes)->save();
        $this->run->refresh();
    }

    public function progress(?string $cursor = null, ?int $records = null): void
    {
        $attributes = [];

        if (filled($cursor)) {
            $attributes['cursor'] = (string) $cursor;
        }

        if ($records !== null) {
            $attributes['records'] = max(0, $records);
        }

        if ($attributes === []) {
            return;
        }

        $this->run->forceFill($attributes)->save();
        $this->run->refresh();
    }

    public function error(string $method, ?string $externalId, ?int $code, string $message): SyncError
    {
        $message = $message !== '' ? $message : __('mypolka.sync.unknownError');

        $error = $this->run->errors()->create([
            'seller_id' => $this->run->seller_id,
            'method' => Str::limit($method !== '' ? $method : 'sync', 255, ''),
            'external_id' => $externalId !== null ? Str::limit($externalId, 128, '') : null,
            'code' => $code !== null ? (string) $code : null,
            'category' => SyncErrorCategory::classify($code, $message, $method)->value,
            'message' => Str::limit($message, 5000),
            'occurred_at' => now(),
        ]);

        $this->errors++;
        $this->run->forceFill(['error' => Str::limit($message, 1000)])->save();
        $this->run->refresh();

        return $error;
    }

    public function complete(int $records): void
    {
        $hasErrors = $this->errors > 0;

        $this->run->forceFill([
            'status' => $hasErrors ? SyncRun::STATUS_PARTIAL : SyncRun::STATUS_SUCCESS,
            'records' => max(0, $records),
            'cursor' => null,
            'error' => $hasErrors
                ? ($this->run->error ?: __('mypolka.sync.completedWithErrors'))
                : null,
            'finished_at' => now(),
        ])->save();

        $this->run->refresh();
    }

    public function fail(Throwable $exception): void
    {
        $message = $exception->getMessage() !== ''
            ? $exception->getMessage()
            : __('mypolka.sync.unknownError');

        $this->run->forceFill([
            'status' => SyncRun::STATUS_FAILED,
            'error' => Str::limit($message, 1000),
            'finished_at' => now(),
        ])->save();

        $this->run->refresh();
    }

    public function failIfActive(Throwable $exception): void
    {
        if (! $this->run->isActive()) {
            return;
        }

        $this->fail($exception);
    }
}
