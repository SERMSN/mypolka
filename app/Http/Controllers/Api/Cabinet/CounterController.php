<?php

namespace App\Http\Controllers\Api\Cabinet;

use App\Http\Controllers\Controller;
use App\Http\Requests\CabinetFilterRequest;
use App\Services\Cabinet\CabinetCounterService;
use App\Services\Cabinet\CabinetReadCache;
use Illuminate\Http\JsonResponse;

class CounterController extends Controller
{
    public function __invoke(
        CabinetFilterRequest $request,
        CabinetCounterService $counters,
        CabinetReadCache $cache,
    ): JsonResponse {
        $seller = $request->user()->ensureSeller();
        $period = $request->period();
        $marketplace = $request->marketplace();

        return response()->json([
            'data' => $cache->rememberCounters(
                $seller,
                $period,
                $marketplace,
                fn (): array => $counters->counts($seller, $period, $marketplace),
            ),
            'meta' => $request->filterMeta(),
        ]);
    }
}
