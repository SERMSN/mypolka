<?php

namespace App\Http\Controllers\Api\Cabinet;

use App\Http\Controllers\Controller;
use App\Http\Requests\CabinetFilterRequest;
use App\Http\Requests\ReviewIndexRequest;
use App\Http\Requests\ReviewReplyRequest;
use App\Services\Cabinet\CabinetCounterService;
use App\Services\Cabinet\CabinetReadCache;
use App\Services\Cabinet\CabinetReviewService;
use App\Services\Ozon\OzonApiException;
use App\Services\Subscriptions\ProductAccessService;
use App\Services\Wb\WbApiException;
use App\Support\Cabinet\CabinetTable;
use Illuminate\Http\JsonResponse;

class ReviewController extends Controller
{
    public function insights(
        CabinetFilterRequest $request,
        CabinetReviewService $service,
        CabinetReadCache $cache,
    ): JsonResponse {
        $seller = $request->user()->ensureSeller();
        $period = $request->period();
        $marketplace = $request->marketplace();
        $data = $cache->rememberPeriodRows(
            'review_insights',
            $seller,
            $period,
            $marketplace,
            fn (): array => $service->insights($seller, $period, $marketplace),
            ! $seller->usesRealData(),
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
        ReviewIndexRequest $request,
        CabinetReviewService $service,
        ProductAccessService $products,
    ): JsonResponse {
        $seller = $request->user()->ensureSeller();
        $access = $products->forSeller($seller);
        $validated = $request->validated();
        $period = $request->period();
        $marketplace = $request->marketplace();
        $rows = collect($service->rows($seller, $period, $marketplace));
        $search = trim((string) ($validated['search'] ?? ''));
        $rating = $validated['rating'] ?? null;
        $answered = $validated['answered'] ?? null;
        $sort = $validated['sort'] ?? 'date';
        $dir = $validated['dir'] ?? 'desc';
        $perPage = (int) ($validated['per_page'] ?? CabinetTable::DEFAULT_PER_PAGE);
        $page = (int) ($validated['page'] ?? 1);

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $rows = $rows->filter(fn (array $row): bool => str_contains(mb_strtolower($row['name']), $needle)
                || str_contains(mb_strtolower($row['sku']), $needle)
                || str_contains(mb_strtolower((string) $row['store']), $needle)
                || str_contains(mb_strtolower($row['text']), $needle)
                || str_contains(mb_strtolower($row['author']), $needle));
        }

        if ($rating !== null && $rating !== '') {
            $rows = $rows->filter(fn (array $row): bool => $row['rating_raw'] === (int) $rating);
        }

        if ($answered !== null && $answered !== '') {
            $expected = $answered === 'answered';
            $rows = $rows->filter(fn (array $row): bool => $row['answered'] === $expected);
        }

        $rows = CabinetTable::sort($rows, $sort, $dir, [
            'name' => fn (array $row) => mb_strtolower($row['name']),
            'date' => fn (array $row) => $row['published_timestamp'],
            'rating' => fn (array $row) => $row['rating_raw'],
            'status' => fn (array $row) => mb_strtolower($row['status']['label']),
        ]);

        $paginator = CabinetTable::paginate($rows, $page, $perPage);
        $stateQuery = array_filter([
            'marketplace' => $marketplace,
            'period' => $period->value,
            'search' => $search,
            'rating' => $rating,
            'answered' => $answered,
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
                'filters' => ['rating' => $rating, 'answered' => $answered],
                'marketplace' => $marketplace,
                'period' => $period->value,
                'url' => route('reviews.index', $stateQuery),
            ],
        ]);
    }

    public function reply(
        ReviewReplyRequest $request,
        string $review,
        CabinetReviewService $service,
        CabinetCounterService $counters,
    ): JsonResponse {
        $seller = $request->user()->ensureSeller();
        $answer = (string) $request->validated()['answer'];
        $period = $request->period();
        $marketplace = $request->marketplace();

        try {
            $replied = $service->reply($seller, $review, $answer);
        } catch (OzonApiException|WbApiException $exception) {
            return response()->json([
                'message' => $exception->status === 403
                    ? __('mypolka.cabinet.reviews.availability.unavailable')
                    : __('mypolka.cabinet.reviews.reply.failed'),
            ], 422);
        }

        if (! $replied) {
            abort(404);
        }

        return response()->json([
            'data' => ['id' => $review, 'answer' => $answer],
            'counters' => $counters->counts($seller, $period, $marketplace),
        ]);
    }
}
