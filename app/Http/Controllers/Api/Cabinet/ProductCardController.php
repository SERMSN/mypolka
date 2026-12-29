<?php

namespace App\Http\Controllers\Api\Cabinet;

use App\Http\Controllers\Controller;
use App\Http\Requests\CabinetFilterRequest;
use App\Http\Requests\ProductCardIndexRequest;
use App\Services\Cabinet\CabinetProductCardService;
use App\Services\Subscriptions\ProductAccessService;
use App\Support\Cabinet\CabinetTable;
use Illuminate\Http\JsonResponse;

class ProductCardController extends Controller
{
    public function insights(CabinetFilterRequest $request, CabinetProductCardService $service): JsonResponse
    {
        $seller = $request->user()->ensureSeller();

        return response()->json([
            'data' => $service->insights($seller, $request->marketplace()),
            'meta' => $request->filterMeta(),
            'state' => [
                'period' => $request->period()->value,
                'marketplace' => $request->marketplace(),
            ],
        ]);
    }

    public function index(
        ProductCardIndexRequest $request,
        CabinetProductCardService $service,
        ProductAccessService $products,
    ): JsonResponse {
        $seller = $request->user()->ensureSeller();
        $access = $products->forSeller($seller);
        $validated = $request->validated();
        $marketplace = $request->marketplace();
        $rows = collect($service->rows($seller, $marketplace));
        $search = trim((string) ($validated['search'] ?? ''));
        $status = $validated['status'] ?? null;
        $missing = $validated['missing'] ?? null;
        $sort = $validated['sort'] ?? 'issues';
        $dir = $validated['dir'] ?? 'desc';
        $perPage = (int) ($validated['per_page'] ?? CabinetTable::DEFAULT_PER_PAGE);
        $page = (int) ($validated['page'] ?? 1);

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $rows = $rows->filter(fn (array $row): bool => str_contains(mb_strtolower($row['name']), $needle)
                || str_contains(mb_strtolower($row['sku']), $needle)
                || str_contains(mb_strtolower((string) $row['store']), $needle)
                || str_contains(mb_strtolower($row['category']), $needle)
                || str_contains(mb_strtolower($row['marketplace']['label']), $needle));
        }

        if ($status !== null && $status !== '') {
            $rows = $rows->filter(fn (array $row): bool => $row['status']['key'] === $status);
        }

        if ($missing !== null && $missing !== '') {
            $rows = $rows->filter(fn (array $row): bool => in_array($missing, $row['missing_keys'], true));
        }

        $rows = CabinetTable::sort($rows, $sort, $dir, [
            'name' => fn (array $row) => mb_strtolower($row['name']),
            'completeness' => fn (array $row) => $row['completeness_raw'],
            'rating' => fn (array $row) => $row['rating_raw'],
            'issues' => fn (array $row) => $row['issues_raw'],
        ]);

        $paginator = CabinetTable::paginate($rows, $page, $perPage);
        $stateQuery = array_filter([
            'marketplace' => $marketplace,
            'period' => $request->period()->value,
            'search' => $search,
            'status' => $status,
            'missing' => $missing,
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
                'filters' => ['status' => $status, 'missing' => $missing],
                'marketplace' => $marketplace,
                'period' => $request->period()->value,
                'url' => route('product-cards.index', $stateQuery),
            ],
        ]);
    }

    public function show(CabinetFilterRequest $request, string $listing, CabinetProductCardService $service): JsonResponse
    {
        $seller = $request->user()->ensureSeller();
        $data = $service->detail($seller, $listing, $request->marketplace());

        if ($data === null) {
            abort(404);
        }

        return response()->json([
            'data' => $data,
            'meta' => $request->filterMeta(),
        ]);
    }
}
