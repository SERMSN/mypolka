<?php

namespace App\Http\Controllers\Api\Cabinet;

use App\Http\Controllers\Controller;
use App\Http\Requests\CabinetFilterRequest;
use App\Http\Requests\FinanceIndexRequest;
use App\Services\Cabinet\CabinetFinanceService;
use App\Services\Cabinet\CabinetReadCache;
use App\Services\Subscriptions\ProductAccessService;
use App\Support\Cabinet\CabinetTable;
use App\Support\Cabinet\FinanceType;
use App\Support\Format;
use App\Support\Ui\BadgeVariants;
use Illuminate\Http\JsonResponse;

class FinanceController extends Controller
{
    public function insights(
        CabinetFilterRequest $request,
        CabinetFinanceService $finance,
        CabinetReadCache $cache,
    ): JsonResponse {
        $seller = $request->user()->ensureSeller();
        $period = $request->period();
        $marketplace = $request->marketplace();
        $data = $cache->rememberPeriodRows(
            'finance_insights',
            $seller,
            $period,
            $marketplace,
            fn (): array => $finance->insights($seller, $period, $marketplace),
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
        FinanceIndexRequest $request,
        CabinetFinanceService $finance,
        ProductAccessService $products,
    ): JsonResponse {
        $seller = $request->user()->ensureSeller();
        $access = $products->forSeller($seller);
        $validated = $request->validated();
        $period = $request->period();
        $marketplace = $request->marketplace();
        [$from, $to] = $period->range();

        $rows = collect($finance->transactions($seller, $period))
            ->filter(fn (array $row): bool => $row['occurred_at']->betweenIncluded($from, $to)
                && ($marketplace === null || $row['marketplace'] === $marketplace));

        $search = trim((string) ($validated['search'] ?? ''));
        $typeFilter = $validated['type'] ?? null;
        $store = $validated['store'] ?? null;
        $sort = $validated['sort'] ?? 'date';
        $dir = $validated['dir'] ?? 'desc';
        $perPage = (int) ($validated['per_page'] ?? CabinetTable::DEFAULT_PER_PAGE);
        $page = (int) ($validated['page'] ?? 1);

        if ($typeFilter !== null && $typeFilter !== '') {
            $rows = $rows->filter(fn (array $row): bool => $row['type'] === $typeFilter);
        }

        if ($store !== null && $store !== '') {
            $rows = $rows->filter(fn (array $row): bool => $row['account_id'] === $store);
        }

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $rows = $rows->filter(function (array $row) use ($needle): bool {
                $type = FinanceType::from($row['type']);

                return str_contains(mb_strtolower($type->label()), $needle)
                    || str_contains(mb_strtolower($type->description()), $needle)
                    || str_contains(mb_strtolower((string) $row['store']), $needle)
                    || str_contains(mb_strtolower((string) $row['document']), $needle);
            });
        }

        $rows = CabinetTable::sort($rows, $sort, $dir, [
            'date' => fn (array $row) => $row['occurred_at']->getTimestamp(),
            'amount' => fn (array $row) => $row['amount'],
            'type' => fn (array $row) => mb_strtolower(FinanceType::from($row['type'])->label()),
        ]);

        $paginator = CabinetTable::paginate($rows, $page, $perPage);
        $stateQuery = array_filter([
            'marketplace' => $marketplace,
            'period' => $period->value,
            'search' => $search,
            'type' => $typeFilter,
            'store' => $store,
            'sort' => $sort,
            'dir' => $dir,
            'page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
        ], fn ($value): bool => $value !== null && $value !== '');

        return response()->json([
            'data' => array_map(fn (array $row): array => $this->present($row), $paginator->items()),
            'meta' => CabinetTable::meta($paginator, $access->tableMeta($paginator->total())),
            'state' => [
                'sort' => $sort,
                'dir' => $dir,
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'search' => $search,
                'filters' => ['type' => $typeFilter, 'store' => $store],
                'marketplace' => $marketplace,
                'period' => $period->value,
                'url' => route('finance.index', $stateQuery),
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function present(array $row): array
    {
        $type = FinanceType::from($row['type']);
        $amount = (float) $row['amount'];
        $marketplace = $row['marketplace'];
        $config = config('marketplaces.'.$marketplace);

        return [
            'id' => $row['id'],
            'date' => Format::date($row['occurred_at']),
            'date_iso' => $row['occurred_at']->toDateTimeString(),
            'type' => [
                'key' => $type->value,
                'label' => $type->label(),
                'badge_class' => BadgeVariants::classes('light', $type->badgeColor(), 'sm'),
            ],
            'amount' => ($amount >= 0 ? '+' : '−').Format::currency(abs($amount)),
            'amount_raw' => $amount,
            'positive' => $amount >= 0,
            'store' => $row['store'],
            'store_id' => $row['account_id'],
            'marketplace' => [
                'key' => $marketplace,
                'label' => __($config['label']),
                'dot_class' => $config['dot_class'],
            ],
            'description' => $type->description(),
            'document' => $row['document'],
        ];
    }
}
