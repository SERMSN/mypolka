<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Seller;
use App\Models\SyncError;
use App\Models\SyncRun;
use App\Services\Admin\AdminAuditLogger;
use App\Services\Ozon\OzonApiException;
use App\Services\Ozon\OzonConnectionService;
use App\Services\Ozon\OzonOperationsService;
use App\Services\Ozon\OzonSyncDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StoreController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'marketplace' => ['nullable', Rule::in(array_keys(config('marketplaces', [])))],
            'connection' => ['nullable', Rule::in(['unchecked', 'connected', 'error'])],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));

        $stores = Seller::query()
            ->with(['user', 'latestSyncRun.latestError'])
            ->withCount(['orders', 'products'])
            ->when($search !== '', function ($query) use ($search): void {
                $needle = '%'.$search.'%';

                $query->where(function ($query) use ($needle): void {
                    $query->where('store_name', 'like', $needle)
                        ->orWhere('ozon_company_name', 'like', $needle)
                        ->orWhereHas('user', fn ($user) => $user
                            ->where('name', 'like', $needle)
                            ->orWhere('email', 'like', $needle));
                });
            })
            ->when($filters['marketplace'] ?? null, fn ($query, $marketplace) => $query
                ->where('marketplace', $marketplace))
            ->when($filters['connection'] ?? null, fn ($query, $connection) => $query
                ->where('connection_status', $connection))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('pages.admin.stores.index', [
            'title' => __('mypolka.admin.stores.title'),
            'stores' => $stores,
            'filters' => $filters,
            'marketplaces' => config('marketplaces', []),
        ]);
    }

    public function show(Seller $store, OzonOperationsService $operations): View
    {
        $store->load(['user.subscription.plan', 'latestSyncRun.latestError'])->loadCount(['orders', 'products']);
        $isOzon = $store->marketplace === 'ozon' && $store->data_source === 'ozon';

        return view('pages.admin.stores.show', [
            'title' => __('mypolka.admin.stores.showTitle'),
            'store' => $store,
            'operations' => $isOzon ? $operations->forStore($store) : null,
            'isOzon' => $isOzon,
            'runs' => SyncRun::query()
                ->where('seller_id', $store->id)
                ->with('latestError')
                ->latest('id')
                ->limit(8)
                ->get(),
            'errors' => SyncError::query()
                ->where('seller_id', $store->id)
                ->with('syncRun')
                ->latest('occurred_at')
                ->latest('id')
                ->limit(8)
                ->get(),
        ]);
    }

    public function checkConnection(
        Request $request,
        Seller $store,
        OzonConnectionService $connection,
        AdminAuditLogger $audit,
    ): RedirectResponse {
        if (! $this->isOzon($store)) {
            return $this->storeRedirect($store)->with('error', __('mypolka.stores.connection.unsupported'));
        }

        $result = $connection->check($store);
        $audit->log($request->user('admin'), 'admin.stores.check', $store, [
            'ok' => $result['ok'],
            'message' => $result['message'],
        ], null, $request);

        return $this->storeRedirect($store)->with(
            $result['ok'] ? 'status' : 'error',
            $result['message'],
        );
    }

    public function syncCatalog(
        Request $request,
        Seller $store,
        OzonSyncDispatcher $dispatcher,
        AdminAuditLogger $audit,
    ): RedirectResponse {
        if (! $this->isOzon($store)) {
            return $this->storeRedirect($store)->with('error', __('mypolka.stores.syncCatalog.unsupported'));
        }

        if ($store->connection_status !== 'connected') {
            return $this->storeRedirect($store)->with('error', __('mypolka.stores.syncCatalog.connectFirst'));
        }

        try {
            $run = $dispatcher->dispatch($store, 'catalog', 'manual');
        } catch (OzonApiException $exception) {
            report($exception);

            return $this->storeRedirect($store)->with('error', __('mypolka.stores.syncCatalog.failed'));
        }

        if ($run === null) {
            return $this->storeRedirect($store)->with('error', __('mypolka.stores.syncCatalog.alreadyRunning'));
        }

        $audit->log($request->user('admin'), 'admin.stores.sync_catalog', $store, [
            'run_id' => $run->id,
        ], null, $request);

        return $this->storeRedirect($store)->with('status', __('mypolka.stores.syncCatalog.queued'));
    }

    public function retrySync(
        Request $request,
        Seller $store,
        SyncRun $run,
        OzonSyncDispatcher $dispatcher,
        AdminAuditLogger $audit,
    ): RedirectResponse {
        abort_unless($run->seller_id === $store->id, 404);

        if (! $this->isOzon($store)) {
            return $this->storeRedirect($store)->with('error', __('mypolka.stores.operations.unsupported'));
        }

        if (! in_array($run->status, [SyncRun::STATUS_FAILED, SyncRun::STATUS_PARTIAL], true)) {
            return $this->storeRedirect($store)->with('error', __('mypolka.stores.operations.retry.notRetryable'));
        }

        try {
            $queued = $dispatcher->dispatch($store, $run->type, $run->mode);
        } catch (OzonApiException $exception) {
            report($exception);

            return $this->storeRedirect($store)->with('error', __('mypolka.stores.operations.retry.failed'));
        }

        if ($queued === null) {
            return $this->storeRedirect($store)->with('error', __('mypolka.stores.operations.retry.alreadyRunning'));
        }

        $audit->log($request->user('admin'), 'admin.stores.retry', $store, [
            'run_id' => $run->id,
            'type' => $queued->type,
            'mode' => $queued->mode,
        ], null, $request);

        return $this->storeRedirect($store)->with('status', __('mypolka.stores.operations.retry.queued'));
    }

    public function reconcile(
        Request $request,
        Seller $store,
        OzonSyncDispatcher $dispatcher,
        AdminAuditLogger $audit,
    ): RedirectResponse {
        $type = (string) $request->input('type', '');

        if (! $this->isOzon($store)) {
            return $this->storeRedirect($store)->with('error', __('mypolka.stores.operations.unsupported'));
        }

        if ($type === '' || ! config('ozon.sync.types.'.$type.'.enabled', false)) {
            return $this->storeRedirect($store)->with('error', __('mypolka.stores.operations.reconcile.unsupported'));
        }

        try {
            $queued = $dispatcher->dispatch($store, $type, 'reconciliation');
        } catch (OzonApiException $exception) {
            report($exception);

            return $this->storeRedirect($store)->with('error', __('mypolka.stores.operations.reconcile.failed'));
        }

        if ($queued === null) {
            return $this->storeRedirect($store)->with('error', __('mypolka.stores.operations.reconcile.alreadyRunning'));
        }

        $audit->log($request->user('admin'), 'admin.stores.reconcile', $store, [
            'run_id' => $queued->id,
            'type' => $type,
        ], null, $request);

        return $this->storeRedirect($store)->with('status', __('mypolka.stores.operations.reconcile.queued'));
    }

    private function isOzon(Seller $store): bool
    {
        return $store->marketplace === 'ozon' && $store->data_source === 'ozon';
    }

    private function storeRedirect(Seller $store): RedirectResponse
    {
        return redirect()->route('admin.stores.show', $store);
    }
}
