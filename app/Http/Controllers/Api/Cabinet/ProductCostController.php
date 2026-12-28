<?php

namespace App\Http\Controllers\Api\Cabinet;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProductCostUpdateRequest;
use App\Services\Cabinet\CabinetDataService;
use App\Services\Cabinet\ProductCostService;
use App\Support\Format;
use Illuminate\Http\JsonResponse;

class ProductCostController extends Controller
{
    public function update(
        ProductCostUpdateRequest $request,
        CabinetDataService $data,
        ProductCostService $costs,
    ): JsonResponse {
        $store = $request->user()->activeStore();

        if ($store === null) {
            return response()->json([
                'message' => __('mypolka.costs.select_store'),
            ], 422);
        }

        $sku = trim((string) $request->validated('sku'));
        $exists = false;

        foreach ($data->catalog($store) as $listing) {
            if ((string) ($listing['sku'] ?? '') === $sku) {
                $exists = true;

                break;
            }
        }

        if (! $exists) {
            return response()->json([
                'message' => __('mypolka.costs.import.errors.unknown_sku'),
            ], 404);
        }

        $cost = (float) $request->validated('cost');
        $entry = $costs->setCost($store, $sku, $cost);

        return response()->json([
            'data' => [
                'sku' => $sku,
                'cost' => Format::currency($cost, 2),
                'cost_raw' => $cost,
                'effective_from' => $entry->effective_from?->toDateString(),
            ],
        ]);
    }
}
