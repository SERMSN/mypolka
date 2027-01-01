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
use App\Services\Wb\WbApiException;
use App\Services\Wb\WbConnectionService;
use App\Services\Wb\WbSyncDispatcher;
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
        $isReal = $store->usesRealData();
        $isOzon = $store->marketplace === 'ozon' && $store->data_source === 'ozon';

        return view('pages.admin.stores.show', [
            'title' => __('mypolka.admin.stores.showTitle'),
            'store' => $store,
            'operations' => $isReal ? $operations->forStore($store) : null,
            'isOzon' => $isOzon,
            'isReal' => $isReal,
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
        WbConnectionService $wbConnection,
        AdminAuditLogger $audit,
    ): RedirectResponse {
        if (! $this->isReal($store)) {
            return $this->storeRedirect($store)->with('error', __('mypolka.stores.connection.unsupported'));
        }

        $result = $store->isWildberries()
            ? $wbConnection->check($store)
            : $connection->check($store);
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
        WbSyncDispatcher $wbDispatcher,
        AdminAuditLogger $audit,
    ): RedirectResponse {
        if (! $this->isReal($store)) {
            return $this->storeRedirect($store)->with('error', __('mypolka.stores.syncCatalog.unsupported'));
        }

        if ($store->connection_status !== 'connected') {
            return $this->storeRedirect($store)->with('error', __('mypolka.stores.syncCatalog.connectFirst'));
        }

        try {
            $run = $this->dispatchSync($store, 'catalog', 'manual', $dispatcher, $wbDispatcher);
        } catch (OzonApiException|WbApiException $exception) {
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
        WbSyncDispatcher $wbDispatcher,
        AdminAuditLogger $audit,
    ): RedirectResponse {
        abort_unless($run->seller_id === $store->id, 404);

        if (! $this->isReal($store)) {
            return $this->storeRedirect($store)->with('error', __('mypolka.stores.operations.unsupported'));
        }

        if (! in_array($run->status, [SyncRun::STATUS_FAILED, SyncRun::STATUS_PARTIAL], true)) {
            return $this->storeRedirect($store)->with('error', __('mypolka.stores.operations.retry.notRetryable'));
        }

        try {
            $queued = $this->dispatchSync($store, $run->type, $run->mode, $dispatcher, $wbDispatcher);
        } catch (OzonApiException|WbApiException $exception) {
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
        WbSyncDispatcher $wbDispatcher,
        AdminAuditLogger $audit,
    ): RedirectResponse {
        $type = (string) $request->input('type', '');

        if (! $this->isReal($store)) {
            return $this->storeRedirect($store)->with('error', __('mypolka.stores.operations.unsupported'));
        }

        $configPrefix = $store->isWildberries() ? 'wb' : 'ozon';

        if ($type === '' || ! config($configPrefix.'.sync.types.'.$type.'.enabled', false)) {
            return $this->storeRedirect($store)->with('error', __('mypolka.stores.operations.reconcile.unsupported'));
        }

        try {
            $queued = $this->dispatchSync($store, $type, 'reconciliation', $dispatcher, $wbDispatcher);
        } catch (OzonApiException|WbApiException $exception) {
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

    private function isReal(Seller $store): bool
    {
        return $store->usesRealData();
    }

    private function dispatchSync(
        Seller $store,
        string $type,
        string $mode,
        OzonSyncDispatcher $dispatcher,
        WbSyncDispatcher $wbDispatcher,
    ): ?SyncRun {
        return $store->isWildberries()
            ? $wbDispatcher->dispatch($store, $type, $mode)
            : $dispatcher->dispatch($store, $type, $mode);
    }

    private function storeRedirect(Seller $store): RedirectResponse
    {
        return redirect()->route('admin.stores.show', $store);
    }
}
