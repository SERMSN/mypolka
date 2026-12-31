<?php

namespace App\Http\Controllers\Api\Cabinet;

use App\Http\Controllers\Controller;
use App\Http\Requests\CabinetFilterRequest;
use App\Http\Requests\StockHistoryRequest;
use App\Http\Requests\StockIndexRequest;
use App\Services\Cabinet\CabinetAnalyticsService;
use App\Services\Cabinet\CabinetReadCache;
use App\Services\Subscriptions\ProductAccessService;
use App\Support\Cabinet\CabinetTable;
use Illuminate\Http\JsonResponse;

class StockController extends Controller
{
    public function insights(
        CabinetFilterRequest $request,
        CabinetAnalyticsService $analytics,
        CabinetReadCache $cache,
    ): JsonResponse {
        $seller = $request->user()->ensureSeller();
        $period = $request->period();
        $marketplace = $request->marketplace();
        $data = $cache->rememberPeriodRows(
            'stock_insights',
            $seller,
            $period,
            $marketplace,
            fn (): array => $analytics->stockInsights($seller, $period, $marketplace),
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
        StockIndexRequest $request,
        CabinetAnalyticsService $analytics,
        ProductAccessService $products,
    ): JsonResponse {
        $seller = $request->user()->ensureSeller();
        $access = $products->forSeller($seller);
        $validated = $request->validated();
        $period = $request->period();
        $marketplace = $request->marketplace();
        $rows = collect($analytics->stockRows($seller, $period, $marketplace));
        $search = trim((string) ($validated['search'] ?? ''));
        $warehouse = $validated['warehouse'] ?? null;
        $sort = $validated['sort'] ?? 'days_of_stock';
        $dir = $validated['dir'] ?? 'asc';
        $perPage = (int) ($validated['per_page'] ?? CabinetTable::DEFAULT_PER_PAGE);
        $page = (int) ($validated['page'] ?? 1);

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $rows = $rows->filter(fn (array $row): bool => str_contains(mb_strtolower($row['name']), $needle)
                || str_contains(mb_strtolower($row['sku']), $needle)
                || str_contains(mb_strtolower((string) $row['store']), $needle)
                || str_contains(mb_strtolower($row['warehouse']['name']), $needle));
        }

        if ($warehouse !== null && $warehouse !== '') {
            $rows = $rows->filter(fn (array $row): bool => $row['warehouse']['id'] === $warehouse);
        }

        $rows = CabinetTable::sort($rows, $sort, $dir, [
            'name' => fn (array $row) => mb_strtolower($row['name']),
            'available' => fn (array $row) => $row['available_raw'],
            'avg_daily_sales' => fn (array $row) => $row['avg_daily_sales_raw'],
            'days_of_stock' => fn (array $row) => $row['days_of_stock_raw'],
            'in_transit' => fn (array $row) => $row['in_transit_raw'],
        ]);

        $paginator = CabinetTable::paginate($rows, $page, $perPage);
        $stateQuery = array_filter([
            'marketplace' => $marketplace,
            'period' => $period->value,
            'search' => $search,
            'warehouse' => $warehouse,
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
                'filters' => ['warehouse' => $warehouse],
                'marketplace' => $marketplace,
                'period' => $period->value,
                'url' => route('stocks.index', $stateQuery),
            ],
        ]);
    }

    public function history(
        StockHistoryRequest $request,
        string $listing,
        CabinetAnalyticsService $analytics,
    ): JsonResponse {
        $seller = $request->user()->ensureSeller();
        $data = $analytics->stockHistory(
            $seller,
            $listing,
            (string) ($request->query('warehouse') ?? ''),
            (string) ($request->query('scheme') ?: 'fbs'),
            $request->period(),
        );

        if ($data === null) {
            abort(404);
        }

        return response()->json([
            'data' => $data,
            'meta' => $request->filterMeta(),
        ]);
    }
}
