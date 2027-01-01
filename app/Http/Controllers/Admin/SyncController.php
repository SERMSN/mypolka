<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Seller;
use App\Models\SyncError;
use App\Models\SyncRun;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SyncController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'store_search' => ['nullable', 'string', 'max:100'],
            'connection' => ['nullable', Rule::in(['unchecked', 'connected', 'error'])],
            'run_status' => ['nullable', Rule::in([
                SyncRun::STATUS_QUEUED,
                SyncRun::STATUS_RUNNING,
                SyncRun::STATUS_SUCCESS,
                SyncRun::STATUS_PARTIAL,
                SyncRun::STATUS_FAILED,
            ])],
            'run_type' => ['nullable', 'string', Rule::in(array_keys(config('ozon.sync.types', []) + config('wb.sync.types', [])))],
        ]);
        $search = trim((string) ($filters['store_search'] ?? ''));
        $ozonStores = Seller::query()
            ->whereIn('marketplace', ['ozon', 'wildberries'])
            ->whereIn('data_source', ['ozon', 'wb']);
        $storeIds = (clone $ozonStores)->pluck('id');
        $lastSuccess = SyncRun::query()
            ->whereIn('seller_id', $storeIds)
            ->where('status', SyncRun::STATUS_SUCCESS)
            ->whereNotNull('finished_at')
            ->max('finished_at');

        $cards = [
            [
                'key' => 'ozon_stores',
                'label' => __('mypolka.admin.sync.cards.stores'),
                'value' => (string) (clone $ozonStores)->count(),
                'hint' => __('mypolka.admin.sync.cards.storesHint', [
                    'connected' => (clone $ozonStores)->where('connection_status', 'connected')->count(),
                ]),
                'icon' => 'layers',
                'tone' => null,
            ],
            [
                'key' => 'active_runs',
                'label' => __('mypolka.admin.sync.cards.activeRuns'),
                'value' => (string) SyncRun::query()
                    ->whereIn('seller_id', $storeIds)
                    ->whereIn('status', [SyncRun::STATUS_QUEUED, SyncRun::STATUS_RUNNING])
                    ->count(),
                'hint' => __('mypolka.admin.sync.cards.activeRunsHint'),
                'icon' => 'time',
                'tone' => null,
            ],
            [
                'key' => 'failed_runs',
                'label' => __('mypolka.admin.sync.cards.failedRuns'),
                'value' => (string) SyncRun::query()
                    ->whereIn('seller_id', $storeIds)
                    ->whereIn('status', [SyncRun::STATUS_FAILED, SyncRun::STATUS_PARTIAL])
                    ->where('finished_at', '>=', now()->subDay())
                    ->count(),
                'hint' => __('mypolka.admin.sync.cards.failedRunsHint'),
                'icon' => 'alert-triangle',
                'tone' => 'amber',
            ],
            [
                'key' => 'errors',
                'label' => __('mypolka.admin.sync.cards.errors'),
                'value' => (string) SyncError::query()
                    ->where('occurred_at', '>=', now()->subDay())
                    ->whereHas('seller', fn ($query) => $query
                        ->whereIn('marketplace', ['ozon', 'wildberries'])
                        ->whereIn('data_source', ['ozon', 'wb']))
                    ->count(),
                'hint' => __('mypolka.admin.sync.cards.errorsHint'),
                'icon' => 'bell',
                'tone' => 'red',
            ],
        ];

        $stores = Seller::query()
            ->whereIn('marketplace', ['ozon', 'wildberries'])
            ->whereIn('data_source', ['ozon', 'wb'])
            ->with(['user', 'latestSyncRun.latestError'])
            ->withCount([
                'orders',
                'products',
                'syncErrors as errors_count',
                'syncRuns as failed_runs_24h' => fn ($query) => $query
                    ->whereIn('status', [SyncRun::STATUS_FAILED, SyncRun::STATUS_PARTIAL])
                    ->where('finished_at', '>=', now()->subDay()),
            ])
            ->when($search !== '', fn ($query) => $this->applyStoreSearch($query, $search))
            ->when($filters['connection'] ?? null, fn ($query, $connection) => $query
                ->where('connection_status', $connection))
            ->orderBy('id')
            ->paginate(10, ['*'], 'stores_page')
            ->withQueryString();

        $runs = SyncRun::query()
            ->whereHas('seller', fn ($query) => $query
                ->whereIn('marketplace', ['ozon', 'wildberries'])
                ->whereIn('data_source', ['ozon', 'wb']))
            ->with(['seller.user', 'latestError'])
            ->when($search !== '', fn ($query) => $query
                ->whereHas('seller', fn ($seller) => $this->applyStoreSearch($seller, $search)))
            ->when($filters['run_status'] ?? null, fn ($query, $status) => $query
                ->where('status', $status))
            ->when($filters['run_type'] ?? null, fn ($query, $type) => $query
                ->where('type', $type))
            ->latest('id')
            ->paginate(10, ['*'], 'runs_page')
            ->withQueryString();

        $errors = SyncError::query()
            ->whereHas('seller', fn ($query) => $query
                ->whereIn('marketplace', ['ozon', 'wildberries'])
                ->whereIn('data_source', ['ozon', 'wb']))
            ->with(['seller.user', 'syncRun'])
            ->when($search !== '', fn ($query) => $query
                ->whereHas('seller', fn ($seller) => $this->applyStoreSearch($seller, $search)))
            ->latest('occurred_at')
            ->latest('id')
            ->paginate(10, ['*'], 'errors_page')
            ->withQueryString();

        return view('pages.admin.sync.index', [
            'title' => __('mypolka.admin.sync.title'),
            'filters' => $filters,
            'cards' => $cards,
            'stores' => $stores,
            'runs' => $runs,
            'errors' => $errors,
            'lastSuccessAt' => $lastSuccess !== null ? Carbon::parse($lastSuccess) : null,
            'runTypes' => array_keys(config('ozon.sync.types', []) + config('wb.sync.types', [])),
        ]);
    }

    private function applyStoreSearch($query, string $search)
    {
        $needle = '%'.$search.'%';

        return $query->where(function ($query) use ($needle): void {
            $query->where('store_name', 'like', $needle)
                ->orWhere('ozon_company_name', 'like', $needle)
                ->orWhereHas('user', fn ($user) => $user
                    ->where('name', 'like', $needle)
                    ->orWhere('email', 'like', $needle));
        });
    }
}
