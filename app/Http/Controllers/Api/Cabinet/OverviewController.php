<?php

namespace App\Http\Controllers\Api\Cabinet;

use App\Http\Controllers\Controller;
use App\Http\Requests\CabinetOverviewRequest;
use App\Services\Cabinet\OverviewService;
use App\Support\Cabinet\CabinetPeriod;
use Illuminate\Http\JsonResponse;

class OverviewController extends Controller
{
    public function __invoke(CabinetOverviewRequest $request, OverviewService $service): JsonResponse
    {
        $seller = $request->user()->ensureSeller();
        $validated = $request->validated();

        $period = CabinetPeriod::fromValue($validated['period'] ?? null);
        $marketplace = $validated['marketplace'] ?? null;

        $payload = $service->build($seller, $period, $marketplace);

        $payload['state'] = [
            'period' => $period->value,
            'marketplace' => $marketplace,
            'url' => route('dashboard', array_filter([
                'period' => $period->value,
                'marketplace' => $marketplace,
            ], fn ($value) => $value !== null && $value !== '')),
        ];

        return response()->json($payload);
    }
}
