<?php

namespace App\Http\Controllers\Api\Cabinet;

use App\Http\Controllers\Controller;
use App\Http\Requests\CabinetFilterRequest;
use App\Http\Requests\ProductIndexRequest;
use App\Services\Cabinet\CabinetAnalyticsService;
use App\Services\Cabinet\CabinetReadCache;
use App\Services\Subscriptions\ProductAccessService;
use App\Support\Cabinet\CabinetTable;
use Illuminate\Http\JsonResponse;

class ProductController extends Controller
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
            'product_insights',
            $seller,
            $period,
            $marketplace,
            fn (): array => $analytics->productInsights($seller, $period, $marketplace),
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
        ProductIndexRequest $request,
        CabinetAnalyticsService $analytics,
        ProductAccessService $products,
    ): JsonResponse {
        $seller = $request->user()->ensureSeller();
        $access = $products->forSeller($seller);
        $validated = $request->validated();
        $period = $request->period();
        $marketplace = $request->marketplace();
        $rows = collect($analytics->productRows($seller, $period, $marketplace));
        $search = trim((string) ($validated['search'] ?? ''));
        $status = $validated['status'] ?? null;
        $cost = $validated['cost'] ?? null;
        $sort = $validated['sort'] ?? 'name';
        $dir = $validated['dir'] ?? 'asc';
        $perPage = (int) ($validated['per_page'] ?? CabinetTable::DEFAULT_PER_PAGE);
        $page = (int) ($validated['page'] ?? 1);

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $rows = $rows->filter(fn (array $row): bool => str_contains(mb_strtolower($row['name']), $needle)
                || str_contains(mb_strtolower($row['sku']), $needle)
                || str_contains(mb_strtolower((string) $row['store']), $needle));
        }

        if ($status !== null && $status !== '') {
            $rows = $rows->filter(fn (array $row): bool => $row['status']['key'] === $status);
        }

        if ($cost === 'missing') {
            $rows = $rows->filter(fn (array $row): bool => $row['cost_raw'] === null);
        }

        $rows = CabinetTable::sort($rows, $sort, $dir, [
            'name' => fn (array $row) => mb_strtolower($row['name']),
            'price' => fn (array $row) => $row['price_raw'],
            'cost' => fn (array $row) => $row['cost_raw'],
            'margin' => fn (array $row) => $row['margin_raw'],
            'stock' => fn (array $row) => $row['stock_raw'],
            'status' => fn (array $row) => $row['status']['key'],
            'revenue' => fn (array $row) => $row['sales']['revenue_raw'],
            'units' => fn (array $row) => $row['sales']['units_raw'],
        ]);

        $paginator = CabinetTable::paginate($rows, $page, $perPage);
        $stateQuery = array_filter([
            'marketplace' => $marketplace,
            'period' => $period->value,
            'search' => $search,
            'status' => $status,
            'cost' => $cost,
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
                'filters' => ['status' => $status, 'cost' => $cost],
                'marketplace' => $marketplace,
                'period' => $period->value,
                'url' => route('products.index', $stateQuery),
            ],
        ]);
    }
}
