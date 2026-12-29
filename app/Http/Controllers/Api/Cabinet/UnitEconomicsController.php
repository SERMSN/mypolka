<?php

namespace App\Http\Controllers\Api\Cabinet;

use App\Http\Controllers\Controller;
use App\Http\Requests\CabinetFilterRequest;
use App\Http\Requests\UnitEconomicsIndexRequest;
use App\Services\Cabinet\CabinetUnitEconomicsService;
use App\Services\Subscriptions\ProductAccessService;
use App\Support\Cabinet\CabinetTable;
use Illuminate\Http\JsonResponse;

class UnitEconomicsController extends Controller
{
    public function insights(CabinetFilterRequest $request, CabinetUnitEconomicsService $service): JsonResponse
    {
        $seller = $request->user()->ensureSeller();
        $period = $request->period();
        $marketplace = $request->marketplace();

        return response()->json([
            'data' => $service->summary($seller, $period, $marketplace),
            'meta' => $request->filterMeta(),
            'state' => [
                'period' => $period->value,
                'marketplace' => $marketplace,
            ],
        ]);
    }

    public function index(
        UnitEconomicsIndexRequest $request,
        CabinetUnitEconomicsService $service,
        ProductAccessService $products,
    ): JsonResponse {
        $seller = $request->user()->ensureSeller();
        $access = $products->forSeller($seller);
        $validated = $request->validated();
        $period = $request->period();
        $marketplace = $request->marketplace();
        $rows = collect($service->rows($seller, $period, $marketplace));
        $search = trim((string) ($validated['search'] ?? ''));
        $sort = $validated['sort'] ?? 'profit';
        $dir = $validated['dir'] ?? 'desc';
        $perPage = (int) ($validated['per_page'] ?? CabinetTable::DEFAULT_PER_PAGE);
        $page = (int) ($validated['page'] ?? 1);

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $rows = $rows->filter(fn (array $row): bool => str_contains(mb_strtolower($row['name']), $needle)
                || str_contains(mb_strtolower($row['sku']), $needle)
                || str_contains(mb_strtolower((string) $row['store']), $needle)
                || str_contains(mb_strtolower($row['marketplace']['label']), $needle));
        }

        $rows = CabinetTable::sort($rows, $sort, $dir, [
            'name' => fn (array $row) => mb_strtolower($row['name']),
            'price' => fn (array $row) => $row['price_raw'],
            'units' => fn (array $row) => $row['units_raw'],
            'revenue' => fn (array $row) => $row['revenue_raw'],
            'profit' => fn (array $row) => $row['profit_raw'],
            'margin' => fn (array $row) => $row['margin_raw'],
            'drr' => fn (array $row) => $row['drr_raw'],
            'profit_per_unit' => fn (array $row) => $row['profit_per_unit_raw'],
        ]);

        $paginator = CabinetTable::paginate($rows, $page, $perPage);
        $stateQuery = array_filter([
            'marketplace' => $marketplace,
            'period' => $period->value,
            'search' => $search,
            'sort' => $sort,
            'dir' => $dir,
            'page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
        ], fn ($value): bool => $value !== null && $value !== '');

        return response()->json([
            'data' => $paginator->items(),
            'meta' => CabinetTable::meta($paginator, $access->tableMeta($paginator->total())),
            'state' => [
                'sort' => $sort,
                'dir' => $dir,
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'search' => $search,
                'filters' => [],
                'marketplace' => $marketplace,
                'period' => $period->value,
                'url' => route('unit-economics.index', $stateQuery),
            ],
        ]);
    }

    public function show(CabinetFilterRequest $request, string $listing, CabinetUnitEconomicsService $service): JsonResponse
    {
        $seller = $request->user()->ensureSeller();
        $data = $service->detail($seller, $listing, $request->period(), $request->marketplace());

        if ($data === null) {
            abort(404);
        }

        return response()->json([
            'data' => $data,
            'meta' => $request->filterMeta(),
        ]);
    }
}
