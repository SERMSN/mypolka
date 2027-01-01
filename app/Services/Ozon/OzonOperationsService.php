<?php

namespace App\Services\Ozon;

use App\Models\Seller;
use App\Models\SyncError;
use App\Models\SyncRun;
use App\Models\User;
use App\Support\Cabinet\CabinetTable;
use App\Support\Format;
use App\Support\Sync\SyncErrorCategory;
use App\Support\Ui\BadgeVariants;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Builds the sync operations view: recent runs, errors, metrics and diagnostics.
 */
class OzonOperationsService
{
    /**
     * Latest runs and errors for every Ozon store of the account.
     *
     * @return array{summary: array<string, mixed>, stores: list<array<string, mixed>>}
     */
    public function allStores(User $user): array
    {
        $stores = $user->stores()
            ->whereIn('marketplace', ['ozon', 'wildberries'])
            ->whereIn('data_source', ['ozon', 'wb'])
            ->orderBy('id')
            ->get();

        $rows = [];
        $failed24h = 0;
        $errorsCount = 0;

        foreach ($stores as $store) {
            $summary = $this->forStore($store)['summary'];
            $failed24h += (int) $summary['failed_24h'] + (int) $summary['partial_24h'];
            $errorsCount += (int) $summary['errors_count'];

            $runs = SyncRun::query()
                ->where('seller_id', $store->id)
                ->with('latestError')
                ->orderByDesc('id')
                ->limit(5)
                ->get();
            $errors = SyncError::query()
                ->where('seller_id', $store->id)
                ->with('syncRun')
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->limit(5)
                ->get();

            $rows[] = [
                'id' => $store->id,
                'name' => $store->store_name,
                'company' => $store->ozon_company_name,
                'connection_status' => $store->connection_status,
                'connection_status_label' => $store->connectionStatusLabel(),
                'connection_status_color' => $store->connectionStatusColor(),
                'performance_status_label' => $store->performanceConnectionStatusLabel(),
                'performance_status_color' => $store->performanceConnectionStatusColor(),
                'last_success' => $summary['last_success'],
                'failed_24h' => (int) $summary['failed_24h'] + (int) $summary['partial_24h'],
                'errors_count' => (int) $summary['errors_count'],
                'runs' => $runs->map(fn (SyncRun $run): array => $this->presentRun($run))->all(),
                'errors' => $errors->map(fn (SyncError $error): array => $this->presentError($error))->all(),
                'operations_url' => route('stores.operations', $store),
                'stores_url' => route('stores.edit', $store),
            ];
        }

        $lastSuccess = SyncRun::query()
            ->whereIn('seller_id', $stores->pluck('id'))
            ->where('status', SyncRun::STATUS_SUCCESS)
            ->whereNotNull('finished_at')
            ->max('finished_at');

        return [
            'summary' => [
                'stores' => count($rows),
                'failed_24h' => $failed24h,
                'errors_count' => $errorsCount,
                'last_success' => $lastSuccess !== null
                    ? Format::dateTime(\Carbon\CarbonImmutable::parse($lastSuccess))
                    : null,
            ],
            'stores' => $rows,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function forStore(Seller $store): array
    {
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
            'types' => collect(config(
                $store->isWildberries() ? 'wb.sync.types' : 'ozon.sync.types',
                [],
            ))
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
     * @param  array<string, string>  $filters
     * @return array{data: array<int, array<string, mixed>>, meta: array<string, mixed>, state: array<string, mixed>}
     */
    public function runsPage(
        Seller $store,
        array $filters,
        string $search,
        string $sort,
        string $dir,
        int $page,
        int $perPage,
    ): array {
        $query = SyncRun::query()
            ->where('seller_id', $store->id)
            ->with('latestError');

        foreach (['type', 'status', 'mode'] as $key) {
            if (filled($filters[$key] ?? null)) {
                $query->where($key, $filters[$key]);
            }
        }

        $search = trim($search);

        if ($search !== '') {
            $this->applyRunSearch($query, $search);
        }

        $sortColumn = match ($sort) {
            'type' => 'type',
            'mode' => 'mode',
            'status' => 'status',
            'records' => 'records',
            default => 'finished_at',
        };

        $query
            ->orderBy($sortColumn, $dir === 'asc' ? 'asc' : 'desc')
            ->orderByDesc('id');

        $paginator = $query->paginate($perPage, ['*'], 'page', max(1, $page));

        if ($paginator->currentPage() > $paginator->lastPage()) {
            $paginator = $query->paginate($perPage, ['*'], 'page', $paginator->lastPage());
        }

        return [
            'data' => $paginator->getCollection()
                ->map(fn (SyncRun $run): array => $this->presentRun($run))
                ->values()
                ->all(),
            'meta' => CabinetTable::meta($paginator),
            'state' => [
                'sort' => $sort,
                'dir' => $dir,
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'search' => $search,
                'filters' => [
                    'type' => (string) ($filters['type'] ?? ''),
                    'status' => (string) ($filters['status'] ?? ''),
                    'mode' => (string) ($filters['mode'] ?? ''),
                ],
            ],
        ];
    }

    /**
     * @param  array<string, string>  $filters
     * @return array{data: array<int, array<string, mixed>>, meta: array<string, mixed>, state: array<string, mixed>}
     */
    public function errorsPage(
        Seller $store,
        array $filters,
        string $search,
        string $sort,
        string $dir,
        int $page,
        int $perPage,
    ): array {
        $query = SyncError::query()
            ->where('seller_id', $store->id)
            ->with('syncRun');

        if (filled($filters['category'] ?? null)) {
            $query->where('category', $filters['category']);
        }

        if (filled($filters['type'] ?? null)) {
            $query->whereHas('syncRun', fn (Builder $query) => $query->where('type', $filters['type']));
        }

        $search = trim($search);

        if ($search !== '') {
            $this->applyErrorSearch($query, $search);
        }

        $sortColumn = match ($sort) {
            'category' => 'category',
            'method' => 'method',
            'code' => 'code',
            default => 'occurred_at',
        };

        $query
            ->orderBy($sortColumn, $dir === 'asc' ? 'asc' : 'desc')
            ->orderByDesc('id');

        $paginator = $query->paginate($perPage, ['*'], 'page', max(1, $page));

        if ($paginator->currentPage() > $paginator->lastPage()) {
            $paginator = $query->paginate($perPage, ['*'], 'page', $paginator->lastPage());
        }

        return [
            'data' => $paginator->getCollection()
                ->map(fn (SyncError $error): array => $this->presentError($error))
                ->values()
                ->all(),
            'meta' => CabinetTable::meta($paginator),
            'state' => [
                'sort' => $sort,
                'dir' => $dir,
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'search' => $search,
                'filters' => [
                    'category' => (string) ($filters['category'] ?? ''),
                    'type' => (string) ($filters['type'] ?? ''),
                ],
            ],
        ];
    }

    private function applyRunSearch(Builder $query, string $search): void
    {
        $needle = '%'.$search.'%';
        $lower = mb_strtolower($search);
        $typeMatches = $this->matchingKeys($this->syncTypeLabels(), $lower);
        $statusMatches = $this->matchingKeys($this->syncStatusLabels(), $lower);
        $modeMatches = $this->matchingKeys($this->syncModeLabels(), $lower);

        $query->where(function (Builder $query) use ($needle, $search, $typeMatches, $statusMatches, $modeMatches): void {
            $query->where('error', 'like', $needle);

            if (ctype_digit($search)) {
                $query->orWhere('id', (int) $search);
            }

            if ($typeMatches !== []) {
                $query->orWhereIn('type', $typeMatches);
            }

            if ($statusMatches !== []) {
                $query->orWhereIn('status', $statusMatches);
            }

            if ($modeMatches !== []) {
                $query->orWhereIn('mode', $modeMatches);
            }
        });
    }

    private function applyErrorSearch(Builder $query, string $search): void
    {
        $needle = '%'.$search.'%';
        $lower = mb_strtolower($search);
        $categoryMatches = $this->matchingKeys(
            collect(SyncErrorCategory::cases())
                ->mapWithKeys(fn (SyncErrorCategory $category): array => [$category->value => $category->label()])
                ->all(),
            $lower,
        );
        $typeMatches = $this->matchingKeys($this->syncTypeLabels(), $lower);

        $query->where(function (Builder $query) use ($needle, $categoryMatches, $typeMatches): void {
            $query
                ->where('method', 'like', $needle)
                ->orWhere('code', 'like', $needle)
                ->orWhere('message', 'like', $needle)
                ->orWhereHas('syncRun', fn (Builder $query) => $query->where('type', 'like', $needle));

            if ($categoryMatches !== []) {
                $query->orWhereIn('category', $categoryMatches);
            }

            if ($typeMatches !== []) {
                $query->orWhereHas('syncRun', fn (Builder $query) => $query->whereIn('type', $typeMatches));
            }
        });
    }

    /**
     * @return array<string, string>
     */
    private function syncTypeLabels(): array
    {
        return collect(config('ozon.sync.types', []) + config('wb.sync.types', []))
            ->mapWithKeys(fn (array $settings, string $type): array => [
                $type => __('mypolka.sync.types.'.$type),
            ])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private function syncStatusLabels(): array
    {
        return collect([
            SyncRun::STATUS_QUEUED,
            SyncRun::STATUS_RUNNING,
            SyncRun::STATUS_SUCCESS,
            SyncRun::STATUS_PARTIAL,
            SyncRun::STATUS_FAILED,
        ])->mapWithKeys(fn (string $status): array => [
            $status => __('mypolka.sync.statuses.'.$status),
        ])->all();
    }

    /**
     * @return array<string, string>
     */
    private function syncModeLabels(): array
    {
        return collect(['manual', 'initial', 'incremental', 'reconciliation'])
            ->mapWithKeys(fn (string $mode): array => [
                $mode => __('mypolka.sync.modes.'.$mode),
            ])
            ->all();
    }

    /**
     * @param  array<string, string>  $labels
     * @return list<string>
     */
    private function matchingKeys(array $labels, string $needle): array
    {
        return array_keys(array_filter(
            $labels,
            fn (string $label): bool => str_contains(mb_strtolower($label), $needle),
        ));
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
            'status_badge_class' => BadgeVariants::classes('light', $run->statusColor(), 'sm'),
            'records' => Format::number((int) $run->records),
            'duration' => $this->duration($run->started_at, $run->finished_at),
            'started_at' => $run->started_at !== null ? Format::dateTime($run->started_at) : null,
            'finished_at' => $run->finished_at !== null ? Format::dateTime($run->finished_at) : null,
            'error' => $run->error,
            'error_category' => $error?->categoryLabel(),
            'error_category_color' => $error?->categoryColor(),
            'error_category_badge_class' => $error
                ? BadgeVariants::classes('light', $error->categoryColor(), 'sm')
                : null,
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
            'id' => $error->id,
            'method' => $error->method,
            'code' => $error->code,
            'category' => $error->categoryLabel(),
            'category_color' => $error->categoryColor(),
            'category_badge_class' => BadgeVariants::classes('light', $error->categoryColor(), 'sm'),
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
