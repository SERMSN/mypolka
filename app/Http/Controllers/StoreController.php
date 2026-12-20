<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreRequest;
use App\Models\Seller;
use App\Services\DemoDataService;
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
        $stores = $user->stores()->withCount('orders')->orderBy('id')->get();

        return view('pages.stores.index', [
            'title' => __('mypolka.meta.stores.title'),
            'stores' => $stores,
            'activeStore' => $context->current($user),
            'storeLimit' => $limit->limitFor($user),
            'canCreate' => $limit->canCreate($user),
            'storeCount' => $stores->count(),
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
        ]);
    }

    public function store(
        StoreRequest $request,
        StoreLimit $limit,
        StoreContext $context,
        DemoDataService $demoData,
    ): RedirectResponse {
        $user = $request->user();

        if (! $limit->canCreate($user)) {
            return redirect()
                ->route('stores.index')
                ->with('error', __('mypolka.stores.limitReached'));
        }

        $data = $request->validated();
        $marketplace = $data['marketplace'];

        $store = DB::transaction(function () use ($user, $data, $marketplace, $demoData): Seller {
            $store = $user->stores()->create([
                'store_name' => $data['store_name'],
                'marketplace' => $marketplace,
                'api_key' => $this->requiresApiKey($marketplace) ? ($data['api_key'] ?? null) : null,
                'client_id' => $this->requiresClientId($marketplace) ? ($data['client_id'] ?? null) : null,
            ]);

            if (config('stores.seed_demo_data', true)) {
                $demoData->seedForSeller($store);
            }

            return $store;
        });

        $context->activate($user, $store);

        return redirect()
            ->route('stores.index')
            ->with('status', __('mypolka.stores.created'));
    }

    public function edit(Request $request, Seller $store): View
    {
        $this->ensureOwnership($request, $store);

        return view('pages.stores.form', [
            'title' => __('mypolka.stores.editTitle'),
            'store' => $store,
            'isEdit' => true,
        ]);
    }

    public function update(StoreRequest $request, Seller $store): RedirectResponse
    {
        $this->ensureOwnership($request, $store);
        $data = $request->validated();
        $marketplace = $data['marketplace'];

        DB::transaction(function () use ($store, $data, $marketplace): void {
            $store->store_name = $data['store_name'];
            $store->marketplace = $marketplace;

            if (! $this->requiresApiKey($marketplace)) {
                $store->api_key = null;
            } elseif (array_key_exists('api_key', $data)) {
                $store->api_key = $data['api_key'];
            }

            if (! $this->requiresClientId($marketplace)) {
                $store->client_id = null;
            } elseif (array_key_exists('client_id', $data)) {
                $store->client_id = $data['client_id'];
            }

            $store->save();
        });

        return redirect()
            ->route('stores.index')
            ->with('status', __('mypolka.stores.updated'));
    }

    public function destroy(
        Request $request,
        Seller $store,
        StoreContext $context,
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

        return redirect()
            ->route('stores.index')
            ->with('status', __('mypolka.stores.deleted'));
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
}
