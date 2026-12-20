<?php

namespace App\Http\Controllers\Api\Cabinet;

use App\Http\Controllers\Controller;
use App\Http\Requests\CabinetFilterRequest;
use App\Services\Cabinet\CabinetCounterService;
use Illuminate\Http\JsonResponse;

class CounterController extends Controller
{
    public function __invoke(CabinetFilterRequest $request, CabinetCounterService $counters): JsonResponse
    {
        $seller = $request->user()->ensureSeller();

        return response()->json([
            'data' => $counters->counts($seller, $request->period(), $request->marketplace()),
            'meta' => $request->filterMeta(),
        ]);
    }
}
