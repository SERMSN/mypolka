<?php

namespace App\Http\Controllers\Api\Cabinet;

use App\Http\Controllers\Controller;
use App\Http\Requests\CabinetFilterRequest;
use App\Services\Cabinet\CabinetReportService;
use Illuminate\Http\JsonResponse;

class ReportController extends Controller
{
    public function insights(CabinetFilterRequest $request, CabinetReportService $service): JsonResponse
    {
        $seller = $request->user()->ensureSeller();
        $period = $request->period();
        $marketplace = $request->marketplace();

        return response()->json([
            'data' => $service->insights($seller, $period, $marketplace),
            'meta' => $request->filterMeta(),
            'state' => [
                'period' => $period->value,
                'marketplace' => $marketplace,
            ],
        ]);
    }
}
