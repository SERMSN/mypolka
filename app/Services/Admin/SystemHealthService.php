<?php

namespace App\Services\Admin;

use App\Models\Seller;
use App\Models\SyncRun;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class SystemHealthService
{
    public const SCHEDULER_HEARTBEAT = 'admin.system.scheduler_last_run';

    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $databaseConnected = false;
        $databaseError = null;

        try {
            DB::connection()->getPdo();
            $databaseConnected = true;
        } catch (Throwable $exception) {
            $databaseError = $exception->getMessage();
        }

        [$pendingJobs, $failedJobs, $recentFailedJobs] = $this->queueData();
        [$schedulerLastRun, $schedulerHealthy] = $this->schedulerData();
        $freeBytes = @disk_free_space(storage_path()) ?: null;
        $totalBytes = @disk_total_space(storage_path()) ?: null;
        $lastSuccess = SyncRun::query()
            ->where('status', SyncRun::STATUS_SUCCESS)
            ->whereNotNull('finished_at')
            ->max('finished_at');

        return [
            'app' => [
                'name' => (string) config('app.name'),
                'environment' => app()->environment(),
                'debug' => (bool) config('app.debug'),
                'laravel' => app()->version(),
                'php' => PHP_VERSION,
                'timezone' => (string) config('app.timezone'),
                'locale' => app()->getLocale(),
            ],
            'database' => [
                'driver' => (string) config('database.default'),
                'name' => (string) config('database.connections.'.config('database.default').'.database'),
                'connected' => $databaseConnected,
                'error' => $databaseError,
            ],
            'queue' => [
                'driver' => (string) config('queue.default'),
                'pending' => $pendingJobs,
                'failed' => $failedJobs,
                'recent_failed' => $recentFailedJobs,
            ],
            'scheduler' => [
                'last_run' => $schedulerLastRun,
                'healthy' => $schedulerHealthy,
            ],
            'cache' => [
                'driver' => (string) config('cache.default'),
                'session' => (string) config('session.driver'),
            ],
            'storage' => [
                'link_exists' => file_exists(public_path('storage')),
                'writable' => is_writable(storage_path()),
                'free' => $freeBytes,
                'total' => $totalBytes,
                'free_percent' => $freeBytes !== null && $totalBytes !== null && $totalBytes > 0
                    ? round($freeBytes / $totalBytes * 100, 1)
                    : null,
            ],
            'sync' => [
                'ozon_stores' => Seller::query()
                    ->whereIn('marketplace', ['ozon', 'wildberries'])
                    ->whereIn('data_source', ['ozon', 'wb'])
                    ->count(),
                'last_success' => $lastSuccess !== null ? Carbon::parse($lastSuccess) : null,
            ],
        ];
    }

    /**
     * @return array{0: int|null, 1: int|null, 2: \Illuminate\Support\Collection<int, array<string, mixed>>}
     */
    private function queueData(): array
    {
        $pending = null;
        $failed = null;
        $recent = collect();

        try {
            if ((string) config('queue.default') === 'database' && Schema::hasTable('jobs')) {
                $pending = DB::table('jobs')->count();
            }
        } catch (Throwable) {
            // Queue tables may be unavailable during setup.
        }

        try {
            if (Schema::hasTable('failed_jobs')) {
                $failed = DB::table('failed_jobs')->count();
                $recent = DB::table('failed_jobs')
                    ->orderByDesc('failed_at')
                    ->limit(5)
                    ->get(['uuid', 'connection', 'queue', 'failed_at', 'exception'])
                    ->map(fn (object $job): array => [
                        'uuid' => (string) $job->uuid,
                        'connection' => (string) $job->connection,
                        'queue' => (string) $job->queue,
                        'failed_at' => Carbon::parse($job->failed_at),
                        'exception' => Str::limit(Str::before((string) $job->exception, "\n"), 300),
                    ]);
            }
        } catch (Throwable) {
            // Failed-job diagnostics are optional.
        }

        return [$pending, $failed, $recent];
    }

    /**
     * @return array{0: Carbon|null, 1: bool}
     */
    private function schedulerData(): array
    {
        try {
            $lastRun = Cache::get(self::SCHEDULER_HEARTBEAT);
        } catch (Throwable) {
            return [null, false];
        }

        if (! is_string($lastRun) || $lastRun === '') {
            return [null, false];
        }

        try {
            $date = Carbon::parse($lastRun);
        } catch (Throwable) {
            return [null, false];
        }

        return [$date, $date->diffInSeconds(now()) <= 180];
    }
}
