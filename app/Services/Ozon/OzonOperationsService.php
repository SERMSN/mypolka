<?php

namespace App\Services\Ozon;

use App\Models\Seller;
use App\Models\SyncError;
use App\Models\SyncRun;
use App\Support\Format;
use App\Support\Sync\SyncErrorCategory;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Builds the sync operations view: recent runs, errors, metrics and diagnostics.
 */
class OzonOperationsService
{
    /**
     * @return array<string, mixed>
     */
    public function forStore(Seller $store): array
    {
        $runs = SyncRun::query()
            ->where('seller_id', $store->id)
            ->with('latestError')
            ->latest('id')
            ->limit(15)
            ->get();
        $errors = SyncError::query()
            ->where('seller_id', $store->id)
            ->with('syncRun')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(15)
            ->get();
        $lastSuccess = SyncRun::query()
            ->where('seller_id', $store->id)
            ->where('status', SyncRun::STATUS_SUCCESS)
            ->whereNotNull('finished_at')
            ->orderByDesc('finished_at')
            ->orderByDesc('id')
            ->first();
        $lastDay = now()->subDay();
        $failedToday = SyncRun::query()
            ->where('seller_id', $store->id)
            ->where('status', SyncRun::STATUS_FAILED)
            ->where('finished_at', '>=', $lastDay)
            ->count();
        $partialToday = SyncRun::query()
            ->where('seller_id', $store->id)
            ->where('status', SyncRun::STATUS_PARTIAL)
            ->where('finished_at', '>=', $lastDay)
            ->count();
        $finished = SyncRun::query()
            ->where('seller_id', $store->id)
            ->whereIn('status', [SyncRun::STATUS_SUCCESS, SyncRun::STATUS_PARTIAL, SyncRun::STATUS_FAILED])
            ->whereNotNull('started_at')
            ->whereNotNull('finished_at')
            ->latest('id')
            ->limit(20)
            ->get();

        return [
            'summary' => [
                'last_success' => $lastSuccess?->finished_at !== null
                    ? Format::dateTime($lastSuccess->finished_at)
                    : null,
                'failed_24h' => $failedToday,
                'partial_24h' => $partialToday,
                'errors_count' => SyncError::query()->where('seller_id', $store->id)->count(),
                'average_duration' => $this->averageDuration($finished),
                'key_expires_at' => $store->api_key_expires_at !== null
                    ? Format::dateTime($store->api_key_expires_at)
                    : null,
                'key_expired' => $store->api_key_expires_at !== null && $store->api_key_expires_at->isPast(),
                'subscription' => $store->subscription_type ?: null,
                'reviews_unavailable' => (bool) $store->reviews_unavailable,
                'reviews_unavailable_reason' => $store->reviews_unavailable
                    ? SyncErrorCategory::labelFor($store->reviews_unavailable_reason)
                    : null,
                'review_read' => $store->reviewReadAvailable(),
                'review_reply' => $store->reviewReplyAvailable(),
                'roles_checked_at' => $store->roles_checked_at !== null
                    ? Format::dateTime($store->roles_checked_at)
                    : null,
                'methods_count' => is_array($store->api_methods) ? count($store->api_methods) : 0,
            ],
            'runs' => $runs->map(fn (SyncRun $run): array => $this->presentRun($run))->all(),
            'errors' => $errors->map(fn (SyncError $error): array => $this->presentError($error))->all(),
            'types' => collect(config('ozon.sync.types', []))
                ->filter(fn (array $settings): bool => (bool) ($settings['enabled'] ?? false))
                ->map(fn (array $settings, string $type): array => [
                    'key' => $type,
                    'label' => __('mypolka.sync.types.'.$type),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentRun(SyncRun $run): array
    {
        $error = $run->latestError;

        return [
            'id' => $run->id,
            'type' => $run->type,
            'type_label' => $run->typeLabel(),
            'mode' => $run->mode,
            'mode_label' => $run->modeLabel(),
            'status' => $run->status,
            'status_label' => $run->statusLabel(),
            'status_color' => $run->statusColor(),
            'records' => Format::number((int) $run->records),
            'duration' => $this->duration($run->started_at, $run->finished_at),
            'started_at' => $run->started_at !== null ? Format::dateTime($run->started_at) : null,
            'finished_at' => $run->finished_at !== null ? Format::dateTime($run->finished_at) : null,
            'error' => $run->error,
            'error_category' => $error?->categoryLabel(),
            'error_category_color' => $error?->categoryColor(),
            'can_retry' => in_array($run->status, [SyncRun::STATUS_FAILED, SyncRun::STATUS_PARTIAL], true),
            'retry_url' => route('stores.sync-runs.retry', ['store' => $run->seller_id, 'run' => $run->id]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentError(SyncError $error): array
    {
        return [
            'method' => $error->method,
            'code' => $error->code,
            'category' => $error->categoryLabel(),
            'category_color' => $error->categoryColor(),
            'message' => $error->message,
            'occurred_at' => $error->occurred_at !== null ? Format::dateTime($error->occurred_at) : null,
            'run_type' => $error->syncRun?->typeLabel(),
        ];
    }

    /**
     * @param  Collection<int, SyncRun>  $runs
     */
    private function averageDuration(Collection $runs): ?string
    {
        $durations = $runs->map(function (SyncRun $run): ?int {
            if ($run->started_at === null || $run->finished_at === null) {
                return null;
            }

            return max(0, (int) $run->started_at->diffInSeconds($run->finished_at, true));
        })->filter(fn (?int $seconds): bool => $seconds !== null);

        if ($durations->isEmpty()) {
            return null;
        }

        $average = (int) round($durations->avg());

        return $this->durationText($average);
    }

    private function duration(?CarbonInterface $start, ?CarbonInterface $end): ?string
    {
        if ($start === null || $end === null) {
            return null;
        }

        return $this->durationText(max(0, (int) $start->diffInSeconds($end, true)));
    }

    private function durationText(int $seconds): string
    {
        if ($seconds < 60) {
            return __('mypolka.sync.duration.seconds', ['seconds' => $seconds]);
        }

        $minutes = intdiv($seconds, 60);
        $remainingSeconds = $seconds % 60;

        if ($minutes < 60) {
            return __('mypolka.sync.duration.minutes_seconds', [
                'minutes' => $minutes,
                'seconds' => $remainingSeconds,
            ]);
        }

        return __('mypolka.sync.duration.hours_minutes', [
            'hours' => intdiv($minutes, 60),
            'minutes' => $minutes % 60,
        ]);
    }
}
