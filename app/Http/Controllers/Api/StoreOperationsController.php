<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOperationsErrorsRequest;
use App\Http\Requests\StoreOperationsRunsRequest;
use App\Models\Seller;
use App\Services\Ozon\OzonOperationsService;
use App\Support\Cabinet\CabinetTable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StoreOperationsController extends Controller
{
    public function runs(
        StoreOperationsRunsRequest $request,
        Seller $store,
        OzonOperationsService $operations,
    ): JsonResponse {
        $this->ensureOwnedOzonStore($request, $store);
        $validated = $request->validated();

        return response()->json($operations->runsPage(
            $store,
            [
                'type' => (string) ($validated['type'] ?? ''),
                'status' => (string) ($validated['status'] ?? ''),
                'mode' => (string) ($validated['mode'] ?? ''),
            ],
            trim((string) ($validated['search'] ?? '')),
            (string) ($validated['sort'] ?? 'finished'),
            (string) ($validated['dir'] ?? 'desc'),
            (int) ($validated['page'] ?? 1),
            (int) ($validated['per_page'] ?? CabinetTable::DEFAULT_PER_PAGE),
        ));
    }

    public function errors(
        StoreOperationsErrorsRequest $request,
        Seller $store,
        OzonOperationsService $operations,
    ): JsonResponse {
        $this->ensureOwnedOzonStore($request, $store);
        $validated = $request->validated();

        return response()->json($operations->errorsPage(
            $store,
            [
                'category' => (string) ($validated['category'] ?? ''),
                'type' => (string) ($validated['type'] ?? ''),
            ],
            trim((string) ($validated['search'] ?? '')),
            (string) ($validated['sort'] ?? 'occurred'),
            (string) ($validated['dir'] ?? 'desc'),
            (int) ($validated['page'] ?? 1),
            (int) ($validated['per_page'] ?? CabinetTable::DEFAULT_PER_PAGE),
        ));
    }

    private function ensureOwnedOzonStore(Request $request, Seller $store): void
    {
        abort_unless($store->user_id === $request->user()->id, 404);
        abort_unless($store->marketplace === 'ozon' && $store->data_source === 'ozon', 404);
    }
}
