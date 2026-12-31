<?php

namespace App\Http\Controllers\Api\Cabinet;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdvertisingIndexRequest;
use App\Http\Requests\CabinetFilterRequest;
use App\Services\Cabinet\CabinetAdvertisingService;
use App\Services\Cabinet\CabinetReadCache;
use App\Services\Subscriptions\ProductAccessService;
use App\Support\Cabinet\CabinetTable;
use Illuminate\Http\JsonResponse;

class AdvertisingController extends Controller
{
    public function insights(
        CabinetFilterRequest $request,
        CabinetAdvertisingService $service,
        CabinetReadCache $cache,
    ): JsonResponse {
        $seller = $request->user()->ensureSeller();
        $period = $request->period();
        $marketplace = $request->marketplace();
        $data = $cache->rememberPeriodRows(
            'advertising_insights',
            $seller,
            $period,
            $marketplace,
            fn (): array => $service->insights($seller, $period, $marketplace),
        );

        return response()->json([
            'data' => $data,
            'meta' => $request->filterMeta(),
            'state' => [
                'period' => $period->value,
                'marketplace' => $marketplace,
            ],
        ]);
    }

    public function index(
        AdvertisingIndexRequest $request,
        CabinetAdvertisingService $service,
        ProductAccessService $products,
    ): JsonResponse {
        $seller = $request->user()->ensureSeller();
        $access = $products->forSeller($seller);
        $validated = $request->validated();
        $period = $request->period();
        $marketplace = $request->marketplace();
        $rows = collect($service->rows($seller, $period, $marketplace));
        $search = trim((string) ($validated['search'] ?? ''));
        $status = $validated['status'] ?? null;
        $type = $validated['type'] ?? null;
        $sort = $validated['sort'] ?? 'name';
        $dir = $validated['dir'] ?? 'asc';
        $perPage = (int) ($validated['per_page'] ?? CabinetTable::DEFAULT_PER_PAGE);
        $page = (int) ($validated['page'] ?? 1);

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $rows = $rows->filter(fn (array $row): bool => str_contains(mb_strtolower($row['name']), $needle)
                || str_contains(mb_strtolower($row['account_name']), $needle)
                || str_contains(mb_strtolower($row['type']['label']), $needle)
                || str_contains(mb_strtolower($row['status']['label']), $needle));
        }

        if ($status !== null && $status !== '') {
            $rows = $rows->filter(fn (array $row): bool => $row['status']['key'] === $status);
        }

        if ($type !== null && $type !== '') {
            $rows = $rows->filter(fn (array $row): bool => $row['type']['key'] === $type);
        }

        $rows = CabinetTable::sort($rows, $sort, $dir, [
            'name' => fn (array $row) => mb_strtolower($row['name']),
            'status' => fn (array $row) => mb_strtolower($row['status']['label']),
            'spend' => fn (array $row) => $row['spend_raw'],
            'revenue' => fn (array $row) => $row['revenue_raw'],
            'drr' => fn (array $row) => $row['drr_raw'],
            'ctr' => fn (array $row) => $row['ctr_raw'],
            'cpc' => fn (array $row) => $row['cpc_raw'],
            'orders' => fn (array $row) => $row['orders_raw'],
        ]);

        $paginator = CabinetTable::paginate($rows, $page, $perPage);
        $stateQuery = array_filter([
            'marketplace' => $marketplace,
            'period' => $period->value,
            'search' => $search,
            'status' => $status,
            'type' => $type,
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
                'filters' => ['status' => $status, 'type' => $type],
                'marketplace' => $marketplace,
                'period' => $period->value,
                'url' => route('advertising.index', $stateQuery),
            ],
        ]);
    }

    public function show(CabinetFilterRequest $request, string $campaign, CabinetAdvertisingService $service): JsonResponse
    {
        $seller = $request->user()->ensureSeller();
        $data = $service->detail($seller, $campaign, $request->period());

        if ($data === null) {
            abort(404);
        }

        return response()->json([
            'data' => $data,
            'meta' => $request->filterMeta(),
        ]);
    }
}
