<?php

namespace App\Services\Wb;

use App\Models\SyncRun;
use App\Services\Cabinet\CabinetReadCache;
use App\Services\Sync\SyncRecorder;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Executes one Wildberries sync run and translates failures into retry/fail decisions.
 */
class WbSyncRunner
{
    public function __construct(private readonly CabinetReadCache $cache) {}

    /**
     * @return array{retry: bool, failed: bool, delay: int, exception: Throwable|null}
     */
    public function run(SyncRun $run, int $attempt = 1, int $maxAttempts = 1): array
    {
        if (! $run->isActive()) {
            return ['retry' => false, 'failed' => false, 'delay' => 0, 'exception' => null];
        }

        $run->loadMissing('seller');
        $recorder = new SyncRecorder($run);
        $recorder->start();

        try {
            $records = $this->execute($run, $recorder);
            $recorder->complete($records);

            return ['retry' => false, 'failed' => false, 'delay' => 0, 'exception' => null];
        } catch (Throwable $exception) {
            $this->recordException($recorder, $exception);

            if ($exception instanceof WbApiException
                && $exception->isRetryable()
                && $attempt < max(1, $maxAttempts)) {
                $delay = $exception->retryAfter ?? $this->backoffDelay($attempt);

                return [
                    'retry' => true,
                    'failed' => false,
                    'delay' => max(1, $delay),
                    'exception' => $exception,
                ];
            }

            $recorder->fail($exception);
            $this->markConnectionError($run, $exception);

            return ['retry' => false, 'failed' => true, 'delay' => 0, 'exception' => $exception];
        } finally {
            $this->cache->invalidateStore($run->seller_id);
        }
    }

    public function fail(int $runId, ?Throwable $exception): void
    {
        $run = SyncRun::query()->find($runId);

        if ($run === null || ! $run->isActive()) {
            return;
        }

        $run->loadMissing('seller');
        $exception ??= new RuntimeException(__('mypolka.sync.unknownError'));
        $recorder = new SyncRecorder($run);

        $this->recordException($recorder, $exception);
        $recorder->fail($exception);
        $this->markConnectionError($run, $exception);
        $this->cache->invalidateStore($run->seller_id);
    }

    private function execute(SyncRun $run, SyncRecorder $recorder): int
    {
        $seller = $run->seller;

        if ($seller === null) {
            throw new WbApiException(0, __('mypolka.sync.storeMissing'), 'sync');
        }

        return match ($run->type) {
            'catalog' => (int) (app(WbCatalogSyncService::class)->sync($seller, $recorder)['products'] ?? 0),
            'prices' => (int) (app(WbPriceSyncService::class)->sync($seller, $recorder)['records'] ?? 0),
            'stocks' => (int) (app(WbStockSyncService::class)->sync($seller, $recorder)['records'] ?? 0),
            'orders' => (int) (app(WbOrderSyncService::class)->sync($seller, $recorder)['records'] ?? 0),
            'returns' => (int) (app(WbReturnSyncService::class)->sync($seller, $recorder)['records'] ?? 0),
            'finance' => (int) (app(WbFinanceSyncService::class)->sync($seller, $recorder)['records'] ?? 0),
            'advertising' => (int) (app(WbAdvertisingSyncService::class)->sync($seller, $recorder)['records'] ?? 0),
            'reviews' => (int) (app(WbReviewSyncService::class)->sync($seller, $recorder)['records'] ?? 0),
            'ratings' => (int) (app(WbRatingSyncService::class)->sync($seller, $recorder)['records'] ?? 0),
            default => throw new WbApiException(
                0,
                __('mypolka.sync.unsupportedType', ['type' => $run->type]),
                'sync',
            ),
        };
    }

    private function recordException(SyncRecorder $recorder, Throwable $exception): void
    {
        if ($exception instanceof WbApiException && $exception->method !== null) {
            return;
        }

        $recorder->error(
            'sync',
            null,
            $exception instanceof WbApiException ? $exception->status : null,
            $exception->getMessage() !== '' ? $exception->getMessage() : __('mypolka.sync.unknownError'),
        );
    }

    private function markConnectionError(SyncRun $run, Throwable $exception): void
    {
        if (! $exception instanceof WbApiException || $exception->status !== 401) {
            return;
        }

        $seller = $run->seller;

        if ($seller === null) {
            return;
        }

        $seller->forceFill([
            'connection_status' => 'error',
            'connection_error' => Str::limit($exception->getMessage(), 1000),
            'connection_checked_at' => now(),
        ])->save();
    }

    private function backoffDelay(int $attempt): int
    {
        $base = max(1, (int) config('wb.sync.retry.base_delay_seconds', 5));
        $max = max($base, (int) config('wb.sync.retry.max_delay_seconds', 300));

        return (int) min($max, $base * (2 ** max(0, $attempt - 1)));
    }
}
