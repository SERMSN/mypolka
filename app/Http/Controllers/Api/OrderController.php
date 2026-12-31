<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CabinetFilterRequest;
use App\Http\Requests\OrderIndexRequest;
use App\Models\Order;
use App\Services\Cabinet\CabinetReadCache;
use App\Services\Orders\OrderPresenter;
use App\Services\Orders\OrderSummaryService;
use App\Services\Subscriptions\ProductAccessService;
use App\Support\Cabinet\CabinetPeriod;
use App\Support\Format;
use Illuminate\Http\JsonResponse;

class OrderController extends Controller
{
    private const SORT_COLUMNS = [
        'date' => 'ordered_at',
        'number' => 'order_number',
        'marketplace' => 'marketplace',
        'total' => 'total',
        'status' => 'status',
    ];

    public function insights(
        CabinetFilterRequest $request,
        OrderSummaryService $summary,
        CabinetReadCache $cache,
    ): JsonResponse {
        $seller = $request->user()->ensureSeller();
        $period = $request->period();
        $marketplace = $request->marketplace();
        $data = $cache->rememberPeriodRows(
            'order_insights',
            $seller,
            $period,
            $marketplace,
            fn (): array => $summary->insights($seller, $period, $marketplace),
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
        OrderIndexRequest $request,
        OrderPresenter $presenter,
        ProductAccessService $products,
    ): JsonResponse {
        $seller = $request->user()->ensureSeller();
        $access = $products->forSeller($seller);
        $validated = $request->validated();

        $sort = $validated['sort'] ?? 'date';
        $dir = $validated['dir'] ?? 'desc';
        $status = $validated['status'] ?? null;
        $search = trim((string) ($validated['search'] ?? ''));
        $marketplace = $request->marketplace();
        $period = isset($validated['period'])
            ? CabinetPeriod::fromValue($validated['period'])
            : null;
        $perPage = (int) ($validated['per_page'] ?? Order::DEFAULT_PER_PAGE);

        $range = $period?->range();

        $query = $products->scopeOrderQuery(
            $seller->orderQuery()->with(['items', 'seller']),
            $access,
        )
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($marketplace, fn ($query) => $query->where('marketplace', $marketplace))
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $needle = '%'.$search.'%';

                $query->where('order_number', 'like', $needle)
                    ->orWhere('external_order_number', 'like', $needle)
                    ->orWhere('customer_name', 'like', $needle)
                    ->orWhereHas('items', fn ($items) => $items
                        ->where('product_name', 'like', $needle)
                        ->orWhere('sku', 'like', $needle));
            }))
            ->when($range, fn ($query) => $query->whereBetween('ordered_at', $range))
            ->orderBy(self::SORT_COLUMNS[$sort], $dir)
            ->orderBy('id', 'desc');

        $orders = $query->paginate($perPage)->withQueryString();

        // A stale/bookmarked page number should show real rows, not an empty table.
        if ($orders->currentPage() > $orders->lastPage()) {
            $orders = $query->paginate($perPage, ['*'], 'page', $orders->lastPage())->withQueryString();
        }

        return response()->json([
            'data' => $orders->getCollection()->map(fn (Order $order) => $presenter->present($order))->values(),
            'meta' => [
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
                'per_page' => $orders->perPage(),
                'total' => $orders->total(),
                'from' => $orders->firstItem(),
                'to' => $orders->lastItem(),
                'summary' => $orders->total() > 0
                    ? __('mypolka.dashboard.orders.showing', [
                        'from' => Format::number($orders->firstItem()),
                        'to' => Format::number($orders->lastItem()),
                        'total' => Format::number($orders->total()),
                    ])
                    : '',
                'pages' => $this->pageItems($orders->currentPage(), $orders->lastPage()),
                'has_previous' => $orders->previousPageUrl() !== null,
                'has_next' => $orders->nextPageUrl() !== null,
                ...$access->tableMeta($orders->total()),
            ],
            'state' => [
                'sort' => $sort,
                'dir' => $dir,
                'page' => $orders->currentPage(),
                'per_page' => $orders->perPage(),
                'search' => $search,
                'status' => $status,
                'marketplace' => $marketplace,
                'period' => $period?->value,
                'url' => route('orders.index', array_filter([
                    'sort' => $sort,
                    'dir' => $dir,
                    'page' => $orders->currentPage(),
                    'per_page' => $orders->perPage(),
                    'search' => $search,
                    'status' => $status,
                    'marketplace' => $marketplace,
                    'period' => $period?->value,
                ], fn ($value) => $value !== null && $value !== '')),
            ],
        ]);
    }

    /**
     * @return list<int|string>
     */
    private function pageItems(int $currentPage, int $lastPage): array
    {
        if ($lastPage <= 7) {
            return range(1, $lastPage);
        }

        $pages = [1];

        if ($currentPage > 4) {
            $pages[] = '...';
        }

        for ($page = max(2, $currentPage - 1); $page <= min($lastPage - 1, $currentPage + 1); $page++) {
            $pages[] = $page;
        }

        if ($currentPage < $lastPage - 3) {
            $pages[] = '...';
        }

        $pages[] = $lastPage;

        return $pages;
    }
}
