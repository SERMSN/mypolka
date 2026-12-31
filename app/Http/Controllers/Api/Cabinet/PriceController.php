<?php

namespace App\Http\Controllers\Api\Cabinet;

use App\Http\Controllers\Controller;
use App\Http\Requests\CabinetFilterRequest;
use App\Http\Requests\PriceIndexRequest;
use App\Services\Cabinet\CabinetPriceService;
use App\Services\Cabinet\CabinetReadCache;
use App\Services\Subscriptions\ProductAccessService;
use App\Support\Cabinet\CabinetTable;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

class PriceController extends Controller
{
    public function insights(
        CabinetFilterRequest $request,
        CabinetPriceService $service,
        CabinetReadCache $cache,
    ): JsonResponse {
        $seller = $request->user()->ensureSeller();
        $period = $request->period();
        $marketplace = $request->marketplace();
        $data = $cache->rememberPeriodRows(
            'price_insights',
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
        PriceIndexRequest $request,
        CabinetPriceService $service,
        ProductAccessService $products,
    ): JsonResponse {
        $seller = $request->user()->ensureSeller();
        $access = $products->forSeller($seller);
        $validated = $request->validated();
        $period = $request->period();
        $marketplace = $request->marketplace();
        $rows = collect($service->rows($seller, $period, $marketplace));
        $search = trim((string) ($validated['search'] ?? ''));
        $sort = $validated['sort'] ?? 'name';
        $dir = $validated['dir'] ?? 'asc';
        $perPage = (int) ($validated['per_page'] ?? CabinetTable::DEFAULT_PER_PAGE);
        $page = (int) ($validated['page'] ?? 1);

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $rows = $rows->filter(fn (array $row): bool => str_contains(mb_strtolower($row['name']), $needle)
                || str_contains(mb_strtolower($row['sku']), $needle)
                || str_contains(mb_strtolower((string) $row['store']), $needle)
                || str_contains(mb_strtolower($row['marketplace']['label']), $needle)
                || str_contains(mb_strtolower($row['marketplace']['short_label']), $needle));
        }

        $rows = CabinetTable::sort($rows, $sort, $dir, [
            'name' => fn (array $row) => mb_strtolower($row['name']),
            'price' => fn (array $row) => $row['price_raw'],
            'change' => fn (array $row) => $row['change_raw'],
            'min' => fn (array $row) => $row['min_raw'],
            'max' => fn (array $row) => $row['max_raw'],
            'updated' => fn (array $row) => CarbonImmutable::parse($row['updated_raw'])->getTimestamp(),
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
                'url' => route('prices.index', $stateQuery),
            ],
        ]);
    }

    public function history(CabinetFilterRequest $request, string $listing, CabinetPriceService $service): JsonResponse
    {
        $seller = $request->user()->ensureSeller();
        $data = $service->history($seller, $listing, $request->period());

        if ($data === null) {
            abort(404);
        }

        return response()->json([
            'data' => $data,
            'meta' => $request->filterMeta(),
        ]);
    }
}
