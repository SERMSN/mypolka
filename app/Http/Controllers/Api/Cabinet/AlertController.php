<?php

namespace App\Http\Controllers\Api\Cabinet;

use App\Http\Controllers\Controller;
use App\Http\Requests\AlertIndexRequest;
use App\Http\Requests\CabinetFilterRequest;
use App\Services\Cabinet\CabinetAlertService;
use App\Services\Cabinet\CabinetCounterService;
use App\Services\Cabinet\CabinetReadCache;
use App\Services\Subscriptions\ProductAccessService;
use App\Support\Cabinet\CabinetTable;
use Illuminate\Http\JsonResponse;

class AlertController extends Controller
{
    public function insights(
        CabinetFilterRequest $request,
        CabinetAlertService $service,
        CabinetReadCache $cache,
    ): JsonResponse {
        $seller = $request->user()->ensureSeller();
        $period = $request->period();
        $marketplace = $request->marketplace();
        $data = $cache->rememberPeriodRows(
            'alert_insights',
            $seller,
            $period,
            $marketplace,
            fn (): array => $service->insights($seller, $period, $marketplace),
            $seller->data_source !== 'ozon',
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
        AlertIndexRequest $request,
        CabinetAlertService $service,
        ProductAccessService $products,
    ): JsonResponse {
        $seller = $request->user()->ensureSeller();
        $access = $products->forSeller($seller);
        $validated = $request->validated();
        $period = $request->period();
        $marketplace = $request->marketplace();
        $rows = collect($service->alerts($seller, $period, $marketplace));
        $search = trim((string) ($validated['search'] ?? ''));
        $severity = $validated['severity'] ?? null;
        $type = $validated['type'] ?? null;
        $status = $validated['status'] ?? null;
        $sort = $validated['sort'] ?? 'created_at';
        $dir = $validated['dir'] ?? 'desc';
        $perPage = (int) ($validated['per_page'] ?? CabinetTable::DEFAULT_PER_PAGE);
        $page = (int) ($validated['page'] ?? 1);

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $rows = $rows->filter(fn (array $row): bool => str_contains(mb_strtolower($row['title']), $needle)
                || str_contains(mb_strtolower($row['description']), $needle)
                || str_contains(mb_strtolower($row['type']['label']), $needle)
                || str_contains(mb_strtolower($row['severity']['label']), $needle));
        }

        if ($severity !== null && $severity !== '') {
            $rows = $rows->filter(fn (array $row): bool => $row['severity']['key'] === $severity);
        }

        if ($type !== null && $type !== '') {
            $rows = $rows->filter(fn (array $row): bool => $row['type']['key'] === $type);
        }

        if ($status !== null && $status !== '') {
            $expected = $status === 'resolved';
            $rows = $rows->filter(fn (array $row): bool => $row['resolved'] === $expected);
        }

        $severityRank = ['info' => 0, 'warning' => 1, 'critical' => 2];

        $rows = CabinetTable::sort($rows, $sort, $dir, [
            'title' => fn (array $row) => mb_strtolower($row['title']),
            'severity' => fn (array $row) => $severityRank[$row['severity']['key']] ?? 0,
            'type' => fn (array $row) => mb_strtolower($row['type']['label']),
            'created_at' => fn (array $row) => $row['created_at_timestamp'],
            'status' => fn (array $row) => $row['status']['key'],
        ]);

        $paginator = CabinetTable::paginate($rows, $page, $perPage);
        $stateQuery = array_filter([
            'marketplace' => $marketplace,
            'period' => $period->value,
            'search' => $search,
            'severity' => $severity,
            'type' => $type,
            'status' => $status,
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
                'filters' => ['severity' => $severity, 'type' => $type, 'status' => $status],
                'marketplace' => $marketplace,
                'period' => $period->value,
                'url' => route('alerts.index', $stateQuery),
            ],
        ]);
    }

    public function resolve(
        CabinetFilterRequest $request,
        string $alert,
        CabinetAlertService $service,
        CabinetCounterService $counters,
    ): JsonResponse {
        $seller = $request->user()->ensureSeller();
        $period = $request->period();
        $marketplace = $request->marketplace();

        if (! $service->resolve($seller, $alert, $period, $marketplace)) {
            abort(404);
        }

        return response()->json([
            'data' => ['id' => $alert, 'resolved' => true],
            'counters' => $counters->counts($seller, $period, $marketplace),
        ]);
    }
}
