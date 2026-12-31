<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreRequest;
use App\Models\Seller;
use App\Models\SyncRun;
use App\Services\Cabinet\CabinetReadCache;
use App\Services\Ozon\OzonApiException;
use App\Services\Ozon\OzonConnectionService;
use App\Services\Ozon\OzonOperationsService;
use App\Services\Ozon\OzonPerformanceClient;
use App\Services\Ozon\OzonSyncDispatcher;
use App\Services\Stores\StoreContext;
use App\Services\Stores\StoreLimit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class StoreController extends Controller
{
    public function index(Request $request, StoreContext $context, StoreLimit $limit): View
    {
        $user = $request->user();
        $stores = $user->stores()->withCount('orders')->with('latestSyncRun.latestError')->orderBy('id')->get();

        return view('pages.stores.index', [
            'title' => __('mypolka.meta.stores.title'),
            'stores' => $stores,
            'activeStore' => $context->current($user),
            'storeLimit' => $limit->limitFor($user),
            'marketplaceLimit' => $limit->marketplaceLimitFor($user),
            'canCreate' => $limit->canCreate($user),
            'storeCount' => $stores->count(),
            'marketplaceCount' => $limit->marketplaceCount($user),
        ]);
    }

    public function create(Request $request, StoreLimit $limit): View|RedirectResponse
    {
        $user = $request->user();

        if (! $limit->canCreate($user)) {
            return redirect()
                ->route('stores.index')
                ->with('error', __('mypolka.stores.limitReached'));
        }

        return view('pages.stores.form', [
            'title' => __('mypolka.stores.createTitle'),
            'store' => null,
            'isEdit' => false,
            'allowedMarketplaces' => $limit->availableMarketplaces($user),
            'marketplaceLimit' => $limit->marketplaceLimitFor($user),
        ]);
    }

    public function store(
        StoreRequest $request,
        StoreLimit $limit,
        StoreContext $context,
        OzonConnectionService $connection,
        CabinetReadCache $cache,
    ): RedirectResponse {
        $user = $request->user();

        if (! $limit->canCreate($user)) {
            return redirect()
                ->route('stores.index')
                ->with('error', __('mypolka.stores.limitReached'));
        }

        $data = $request->validated();
        $marketplace = $data['marketplace'];

        if (! $limit->canUseMarketplace($user, $marketplace)) {
            return redirect()
                ->route('stores.index')
                ->with('error', __('mypolka.stores.marketplaceLimitReached'));
        }

        $isOzon = $marketplace === 'ozon';
        $dataSource = $this->dataSourceFor($marketplace);

        $store = DB::transaction(function () use ($user, $data, $marketplace, $isOzon, $dataSource): Seller {
            return $user->stores()->create([
                'store_name' => $data['store_name'],
                'marketplace' => $marketplace,
                'data_source' => $dataSource,
                'connection_status' => 'unchecked',
                'api_key' => $this->requiresApiKey($marketplace) ? ($data['api_key'] ?? null) : null,
                'client_id' => $this->requiresClientId($marketplace) ? ($data['client_id'] ?? null) : null,
                'performance_client_id' => $isOzon ? ($data['performance_client_id'] ?? null) : null,
                'performance_client_secret' => $isOzon ? ($data['performance_client_secret'] ?? null) : null,
            ]);
        });

        $context->activate($user, $store);
        $cache->invalidateUser($user);
        $redirect = redirect()->route('stores.index');

        if ($request->boolean('check') && $dataSource === 'ozon') {
            $result = $connection->check($store);

            return $redirect->with($result['ok'] ? 'status' : 'error', $result['message']);
        }

        return $redirect->with('status', __('mypolka.stores.created'));
    }

    public function edit(Request $request, Seller $store): View
    {
        $this->ensureOwnership($request, $store);
        $store->loadMissing('latestSyncRun');

        return view('pages.stores.form', [
            'title' => __('mypolka.stores.editTitle'),
            'store' => $store,
            'isEdit' => true,
        ]);
    }

    public function update(
        StoreRequest $request,
        Seller $store,
        OzonConnectionService $connection,
        CabinetReadCache $cache,
    ): RedirectResponse {
        $this->ensureOwnership($request, $store);
        $data = $request->validated();
        $identityLocked = filled($store->marketplace);
        $marketplace = $identityLocked ? $store->marketplace : $data['marketplace'];
        $storeName = $identityLocked
            ? ($store->ozon_company_name ?: $store->store_name)
            : $data['store_name'];
        $isOzon = $marketplace === 'ozon';
        $oldApiKey = $store->api_key;
        $oldClientId = $store->client_id;
        $oldPerformanceClientId = $store->performance_client_id;
        $oldPerformanceSecret = $store->performance_client_secret;
        $oldDataSource = $store->data_source;

        $newApiKey = $oldApiKey;
        if (! $this->requiresApiKey($marketplace)) {
            $newApiKey = null;
        } elseif (filled($data['api_key'] ?? null)) {
            $newApiKey = $data['api_key'];
        }

        $newClientId = $oldClientId;
        if (! $this->requiresClientId($marketplace)) {
            $newClientId = null;
        } elseif (array_key_exists('client_id', $data)) {
            $newClientId = filled($data['client_id']) ? $data['client_id'] : null;
        }

        $newPerformanceClientId = $isOzon ? $oldPerformanceClientId : null;
        if ($isOzon && array_key_exists('performance_client_id', $data)) {
            $newPerformanceClientId = filled($data['performance_client_id']) ? $data['performance_client_id'] : null;
        }

        $newPerformanceSecret = $isOzon ? $oldPerformanceSecret : null;
        if ($isOzon && filled($data['performance_client_secret'] ?? null)) {
            $newPerformanceSecret = $data['performance_client_secret'];
        }

        $newDataSource = $oldDataSource === 'demo' ? 'demo' : $this->dataSourceFor($marketplace);
        $credentialsChanged = $newApiKey !== $oldApiKey || $newClientId !== $oldClientId;
        $performanceCredentialsChanged = $newPerformanceClientId !== $oldPerformanceClientId
            || $newPerformanceSecret !== $oldPerformanceSecret;

        DB::transaction(function () use (
            $store,
            $storeName,
            $marketplace,
            $newApiKey,
            $newClientId,
            $newPerformanceClientId,
            $newPerformanceSecret,
            $newDataSource,
            $credentialsChanged,
            $performanceCredentialsChanged,
        ): void {
            $store->store_name = $storeName;
            $store->marketplace = $marketplace;
            $store->data_source = $newDataSource;
            $store->api_key = $newApiKey;
            $store->client_id = $newClientId;
            $store->performance_client_id = $newPerformanceClientId;
            $store->performance_client_secret = $newPerformanceSecret;

            if ($newDataSource !== 'ozon' || $credentialsChanged) {
                $store->connection_status = 'unchecked';
                $store->connection_error = null;
                $store->connection_checked_at = null;
                $store->ozon_company_name = null;
                $store->currency_code = null;
                $store->subscription_type = null;
                $store->api_key_expires_at = null;
                $store->api_methods = null;
                $store->roles_checked_at = null;
                $store->reviews_synced_at = null;
                $store->reviews_unavailable = false;
                $store->reviews_unavailable_reason = null;
            }

            if ($newDataSource !== 'ozon' || $performanceCredentialsChanged) {
                $store->performance_connection_status = 'unchecked';
                $store->performance_connection_error = null;
                $store->performance_checked_at = null;
            }

            $store->save();
        });

        $store->refresh();
        $cache->invalidateStore($store->id);

        if ($newDataSource !== 'ozon' || $performanceCredentialsChanged) {
            OzonPerformanceClient::forgetToken($store);
        }

        $redirect = redirect()->route('stores.index');

        if ($request->boolean('check') && $newDataSource === 'ozon') {
            $result = $connection->check($store);

            return $redirect->with($result['ok'] ? 'status' : 'error', $result['message']);
        }

        return $redirect->with('status', __('mypolka.stores.updated'));
    }

    public function destroy(
        Request $request,
        Seller $store,
        StoreContext $context,
        CabinetReadCache $cache,
    ): RedirectResponse {
        $this->ensureOwnership($request, $store);
        $user = $request->user();

        if ($user->stores()->count() <= 1) {
            return redirect()
                ->route('stores.index')
                ->with('error', __('mypolka.stores.cannotDeleteLast'));
        }

        $wasActive = $context->current($user)?->is($store) ?? false;

        $store->delete();

        if ($wasActive) {
            $context->clear();
        }

        $cache->invalidateUser($user);

        return redirect()
            ->route('stores.index')
            ->with('status', __('mypolka.stores.deleted'));
    }

    public function checkConnection(Request $request, Seller $store, OzonConnectionService $connection): RedirectResponse
    {
        $this->ensureOwnership($request, $store);

        if ($store->marketplace !== 'ozon' || $store->data_source !== 'ozon') {
            return redirect()
                ->route('stores.index')
                ->with('error', __('mypolka.stores.connection.unsupported'));
        }

        $result = $connection->check($store);

        return redirect()
            ->route('stores.index')
            ->with($result['ok'] ? 'status' : 'error', $result['message']);
    }

    public function syncCatalog(Request $request, Seller $store, OzonSyncDispatcher $dispatcher): RedirectResponse
    {
        $this->ensureOwnership($request, $store);
        $redirect = redirect()->route('stores.index');

        if ($store->marketplace !== 'ozon' || $store->data_source !== 'ozon') {
            return $redirect->with('error', __('mypolka.stores.syncCatalog.unsupported'));
        }

        if ($store->connection_status !== 'connected') {
            return $redirect->with('error', __('mypolka.stores.syncCatalog.connectFirst'));
        }

        try {
            $run = $dispatcher->dispatch($store, 'catalog', 'manual');
        } catch (OzonApiException $exception) {
            report($exception);

            return $redirect->with('error', __('mypolka.stores.syncCatalog.failed'));
        }

        if ($run === null) {
            return $redirect->with('error', __('mypolka.stores.syncCatalog.alreadyRunning'));
        }

        return $redirect->with('status', __('mypolka.stores.syncCatalog.queued'));
    }

    public function operations(Request $request, Seller $store, OzonOperationsService $operations): View|RedirectResponse
    {
        $this->ensureOwnership($request, $store);

        if ($store->marketplace !== 'ozon' || $store->data_source !== 'ozon') {
            return redirect()
                ->route('stores.index')
                ->with('error', __('mypolka.stores.operations.unsupported'));
        }

        $store->loadMissing('latestSyncRun.latestError');

        return view('pages.stores.operations', [
            'title' => __('mypolka.stores.operations.title'),
            'store' => $store,
            'operations' => $operations->forStore($store),
        ]);
    }

    public function operationsAll(Request $request, OzonOperationsService $operations): View
    {
        return view('pages.stores.operations-all', [
            'title' => __('mypolka.meta.sync.title'),
            'operations' => $operations->allStores($request->user()),
        ]);
    }

    public function retrySync(
        Request $request,
        Seller $store,
        SyncRun $run,
        OzonSyncDispatcher $dispatcher,
    ): RedirectResponse {
        $this->ensureOwnership($request, $store);
        abort_unless($run->seller_id === $store->id, 404);
        $redirect = redirect()->route('stores.operations', $store);

        if (! in_array($run->status, [SyncRun::STATUS_FAILED, SyncRun::STATUS_PARTIAL], true)) {
            return $redirect->with('error', __('mypolka.stores.operations.retry.notRetryable'));
        }

        try {
            $queued = $dispatcher->dispatch($store, $run->type, $run->mode);
        } catch (OzonApiException $exception) {
            report($exception);

            return $redirect->with('error', __('mypolka.stores.operations.retry.failed'));
        }

        if ($queued === null) {
            return $redirect->with('error', __('mypolka.stores.operations.retry.alreadyRunning'));
        }

        return $redirect->with('status', __('mypolka.stores.operations.retry.queued'));
    }

    public function reconcile(
        Request $request,
        Seller $store,
        OzonSyncDispatcher $dispatcher,
    ): RedirectResponse {
        $this->ensureOwnership($request, $store);
        $redirect = redirect()->route('stores.operations', $store);
        $type = (string) $request->input('type', '');

        if ($store->marketplace !== 'ozon' || $store->data_source !== 'ozon') {
            return $redirect->with('error', __('mypolka.stores.operations.unsupported'));
        }

        if ($type === '' || ! config('ozon.sync.types.'.$type.'.enabled', false)) {
            return $redirect->with('error', __('mypolka.stores.operations.reconcile.unsupported'));
        }

        try {
            $queued = $dispatcher->dispatch($store, $type, 'reconciliation');
        } catch (OzonApiException $exception) {
            report($exception);

            return $redirect->with('error', __('mypolka.stores.operations.reconcile.failed'));
        }

        if ($queued === null) {
            return $redirect->with('error', __('mypolka.stores.operations.reconcile.alreadyRunning'));
        }

        return $redirect->with('status', __('mypolka.stores.operations.reconcile.queued'));
    }

    public function activate(Request $request, Seller $store, StoreContext $context): RedirectResponse
    {
        $this->ensureOwnership($request, $store);
        $context->activate($request->user(), $store);

        return $this->redirectBack($request);
    }

    public function activateAll(Request $request, StoreContext $context): RedirectResponse
    {
        if (! $request->user()->stores()->exists()) {
            return redirect()->route('stores.index');
        }

        $context->activateAll($request->user());

        return $this->redirectBack($request);
    }

    private function redirectBack(Request $request): RedirectResponse
    {
        $redirect = (string) $request->input('redirect', '');

        if ($redirect !== '' && str_starts_with($redirect, '/') && ! str_starts_with($redirect, '//')) {
            return redirect($redirect);
        }

        return redirect()->route('dashboard');
    }

    private function ensureOwnership(Request $request, Seller $store): void
    {
        abort_unless($store->user_id === $request->user()->id, 404);
    }

    private function requiresApiKey(string $marketplace): bool
    {
        return (bool) data_get(config('marketplaces.'.$marketplace), 'connection.api_key', true);
    }

    private function requiresClientId(string $marketplace): bool
    {
        return (bool) data_get(config('marketplaces.'.$marketplace), 'connection.client_id', false);
    }

    private function dataSourceFor(string $marketplace): string
    {
        return $marketplace === 'ozon' ? 'ozon' : 'none';
    }
}
