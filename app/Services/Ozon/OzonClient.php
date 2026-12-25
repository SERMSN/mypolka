<?php

namespace App\Services\Ozon;

use App\Models\Seller;
use App\Services\Sync\SyncRecorder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Minimal Seller API client. Additional methods are added as the Ozon
 * integration is rolled out.
 */
class OzonClient
{
    public function __construct(
        private readonly Seller $store,
        private readonly ?OzonRequestLimiter $limiter = null,
        private readonly ?SyncRecorder $recorder = null,
        private readonly bool $recordErrors = true,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function roles(): array
    {
        return $this->post('/v1/roles');
    }

    /**
     * @return array<string, mixed>
     */
    public function sellerInfo(): array
    {
        return $this->post('/v1/seller/info');
    }

    /**
     * @param  array<string, mixed>  $filter
     * @return array<string, mixed>
     */
    public function productList(array $filter = [], int $limit = 1000, ?string $lastId = null): array
    {
        $response = $this->post('/v3/product/list', [
            'filter' => $filter === [] ? (object) [] : $filter,
            'last_id' => $lastId ?? '',
            'limit' => $limit,
        ]);

        return is_array($response['result'] ?? null) ? $response['result'] : [];
    }

    /**
     * @param  list<string>  $productIds
     * @return list<array<string, mixed>>
     */
    public function productInfoList(array $productIds): array
    {
        $response = $this->post('/v3/product/info/list', [
            'product_id' => array_values($productIds),
        ]);

        return is_array($response['items'] ?? null) ? $response['items'] : [];
    }

    /**
     * @param  list<string>  $productIds
     * @return array{items: list<array<string, mixed>>, last_id: string}
     */
    public function productAttributes(array $productIds, int $limit = 1000, ?string $lastId = null): array
    {
        $response = $this->post('/v4/product/info/attributes', [
            'filter' => [
                'product_id' => array_values($productIds),
                'visibility' => 'ALL',
            ],
            'limit' => $limit,
            'last_id' => $lastId ?? '',
            'sort_dir' => 'ASC',
        ]);

        return [
            'items' => is_array($response['result'] ?? null) ? $response['result'] : [],
            'last_id' => isset($response['last_id']) ? (string) $response['last_id'] : '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function productDescription(?string $offerId, ?string $productId = null): array
    {
        $payload = [];
        if (filled($offerId)) {
            $payload['offer_id'] = (string) $offerId;
        }
        if (filled($productId)) {
            $payload['product_id'] = (string) $productId;
        }

        $response = $this->post('/v1/product/info/description', $payload);

        return is_array($response['result'] ?? null) ? $response['result'] : [];
    }

    /**
     * @param  list<string>  $skus
     * @return list<array<string, mixed>>
     */
    public function productRatings(array $skus): array
    {
        $response = $this->post('/v1/product/rating-by-sku', [
            'skus' => array_values($skus),
        ]);

        return is_array($response['products'] ?? null) ? $response['products'] : [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function categoryTree(): array
    {
        $response = $this->post('/v1/description-category/tree');

        return is_array($response['result'] ?? null) ? $response['result'] : [];
    }

    /**
     * @param  array<string, mixed>  $filter
     * @return array{items: list<array<string, mixed>>, cursor: string}
     */
    public function productPrices(array $filter = [], int $limit = 1000, ?string $cursor = null): array
    {
        $response = $this->post('/v5/product/info/prices', [
            'filter' => $filter === [] ? (object) [] : $filter,
            'cursor' => $cursor ?? '',
            'limit' => $limit,
        ]);

        return [
            'items' => is_array($response['items'] ?? null) ? $response['items'] : [],
            'cursor' => isset($response['cursor']) ? (string) $response['cursor'] : '',
        ];
    }

    /**
     * @param  array<string, mixed>  $filter
     * @return array{items: list<array<string, mixed>>, cursor: string}
     */
    public function productStocks(array $filter = [], int $limit = 1000, ?string $cursor = null): array
    {
        $response = $this->post('/v4/product/info/stocks', [
            'filter' => $filter === [] ? (object) [] : $filter,
            'cursor' => $cursor ?? '',
            'limit' => $limit,
        ]);

        return [
            'items' => is_array($response['items'] ?? null) ? $response['items'] : [],
            'cursor' => isset($response['cursor']) ? (string) $response['cursor'] : '',
        ];
    }

    /**
     * @param  list<string>  $offerIds
     * @param  list<string>  $skus
     * @return array{products: list<array<string, mixed>>, cursor: string, has_next: bool}
     */
    public function productStocksByWarehouse(
        string $scheme,
        array $offerIds = [],
        array $skus = [],
        int $limit = 1000,
        ?string $cursor = null,
    ): array {
        $path = strtolower($scheme) === 'fbo'
            ? '/v1/product/info/stocks-by-warehouse/fbo'
            : '/v2/product/info/stocks-by-warehouse/fbs';

        $payload = [
            'limit' => $limit,
            'cursor' => $cursor ?? '',
        ];

        if ($offerIds !== []) {
            $payload['offer_id'] = array_values($offerIds);
        }

        if ($skus !== []) {
            $payload['sku'] = array_values($skus);
        }

        $response = $this->post($path, $payload);

        return [
            'products' => is_array($response['products'] ?? null) ? $response['products'] : [],
            'cursor' => isset($response['cursor']) ? (string) $response['cursor'] : '',
            'has_next' => (bool) ($response['has_next'] ?? false),
        ];
    }

    /**
     * @param  list<string>  $skus
     * @param  list<string>  $warehouseIds
     * @return list<array<string, mixed>>
     */
    public function analyticsStocks(array $skus = [], array $warehouseIds = []): array
    {
        $payload = [];

        if ($skus !== []) {
            $payload['skus'] = array_values($skus);
        }

        if ($warehouseIds !== []) {
            $payload['warehouse_ids'] = array_values($warehouseIds);
        }

        $response = $this->post('/v1/analytics/stocks', $payload);

        return is_array($response['items'] ?? null) ? $response['items'] : [];
    }

    /**
     * @param  array<string, mixed>  $filter
     * @param  array<string, mixed>  $with
     * @return array{postings: list<array<string, mixed>>, cursor: string, has_next: bool}
     */
    public function postings(
        string $scheme,
        array $filter = [],
        array $with = [],
        int $limit = 100,
        ?string $cursor = null,
    ): array {
        $path = strtolower($scheme) === 'fbo'
            ? '/v3/posting/fbo/list'
            : '/v4/posting/fbs/list';

        $response = $this->post($path, [
            'filter' => $filter === [] ? (object) [] : $filter,
            'limit' => $limit,
            'cursor' => $cursor ?? '',
            'with' => $with === [] ? (object) [] : $with,
            'sort_dir' => 'ASC',
        ]);

        return [
            'postings' => is_array($response['postings'] ?? null) ? $response['postings'] : [],
            'cursor' => isset($response['cursor']) ? (string) $response['cursor'] : '',
            'has_next' => (bool) ($response['has_next'] ?? false),
        ];
    }

    /**
     * @param  array<string, mixed>  $filter
     * @return array{returns: list<array<string, mixed>>, has_next: bool}
     */
    public function returns(array $filter = [], int $limit = 500, int $lastId = 0): array
    {
        $response = $this->post('/v1/returns/list', [
            'filter' => $filter === [] ? (object) [] : $filter,
            'limit' => $limit,
            'last_id' => $lastId,
        ]);

        return [
            'returns' => is_array($response['returns'] ?? null) ? $response['returns'] : [],
            'has_next' => (bool) ($response['has_next'] ?? false),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function financeAccrualTypes(): array
    {
        $response = $this->post('/v1/finance/accrual/types');

        return is_array($response['accrual_types'] ?? null) ? $response['accrual_types'] : [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function financeAccrualsByDay(string $date): array
    {
        $response = $this->post('/v1/finance/accrual/by-day', ['date' => $date]);

        return is_array($response['accruals'] ?? null) ? $response['accruals'] : [];
    }

    /**
     * @param  list<string>  $postingNumbers
     * @return list<array<string, mixed>>
     */
    public function financeAccrualsByPostings(array $postingNumbers): array
    {
        $response = $this->post('/v1/finance/accrual/postings', [
            'posting_numbers' => array_values($postingNumbers),
        ]);

        return is_array($response['posting_accruals'] ?? null) ? $response['posting_accruals'] : [];
    }

    /**
     * @return array<string, mixed>
     */
    public function financeBalance(string $dateFrom, string $dateTo): array
    {
        return $this->post('/v1/finance/balance', [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{reviews: list<array<string, mixed>>, has_next: bool, last_id: string}
     */
    public function reviews(
        array $filters = [],
        int $limit = 100,
        ?string $lastId = null,
        string $sortDir = 'DESC',
    ): array {
        $response = $this->post('/v2/review/list', [
            'filters' => $filters === [] ? (object) [] : $filters,
            'limit' => $limit,
            'last_id' => $lastId ?? '',
            'sort_dir' => $sortDir,
        ]);

        return [
            'reviews' => is_array($response['reviews'] ?? null) ? $response['reviews'] : [],
            'has_next' => (bool) ($response['has_next'] ?? false),
            'last_id' => isset($response['last_id']) ? (string) $response['last_id'] : '',
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{comments: list<array<string, mixed>>, offset: int}
     */
    public function reviewComments(
        ?string $reviewId = null,
        array $filters = [],
        int $limit = 100,
        int $offset = 0,
        string $sortDir = 'ASC',
    ): array {
        $payload = [
            'filter' => $filters === [] ? (object) [] : $filters,
            'limit' => $limit,
            'offset' => $offset,
            'sort_dir' => $sortDir,
        ];

        if ($reviewId !== null && $reviewId !== '') {
            $payload['review_id'] = $reviewId;
        }

        $response = $this->post('/v1/review/comment/list', $payload);
        $comments = is_array($response['comments'] ?? null) ? $response['comments'] : [];

        return [
            'comments' => $comments,
            'offset' => isset($response['offset']) ? (int) $response['offset'] : $offset + count($comments),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function createReviewComment(string $reviewId, string $text): array
    {
        return $this->post('/v1/review/comment/create', [
            'review_id' => $reviewId,
            'text' => $text,
            'mark_review_as_processed' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function post(string $path, array $payload = []): array
    {
        if (blank($this->store->client_id) || blank($this->store->api_key)) {
            $exception = new OzonApiException(0, __('mypolka.ozon.credentialsMissing'), $path);
            $this->recordError($exception);

            throw $exception;
        }

        $baseUrl = rtrim((string) config('ozon.seller_base_url'), '/');
        if ($baseUrl === '') {
            $exception = new OzonApiException(0, __('mypolka.ozon.baseUrlMissing'), $path);
            $this->recordError($exception);

            throw $exception;
        }

        try {
            ($this->limiter ?? app(OzonRequestLimiter::class))->acquire($this->store, $path);

            $response = Http::withHeaders([
                'Client-Id' => (string) $this->store->client_id,
                'Api-Key' => (string) $this->store->api_key,
            ])
                ->acceptJson()
                ->asJson()
                ->timeout((int) config('ozon.timeout', 10))
                ->connectTimeout((int) config('ozon.connect_timeout', 5))
                ->post($baseUrl.$path, $payload === [] ? (object) [] : $payload);
        } catch (OzonApiException $exception) {
            $this->recordError($exception);

            throw $exception;
        } catch (ConnectionException $exception) {
            $apiException = new OzonApiException(0, $exception->getMessage(), $path);
            $this->recordError($apiException);

            throw $apiException;
        }

        if ($response->failed()) {
            $message = $response->json('message') ?? $response->json('error');
            if (! is_string($message) || trim($message) === '') {
                $message = trim($response->body());
            }

            $apiException = new OzonApiException(
                $response->status(),
                $message !== '' ? $message : __('mypolka.ozon.requestFailed'),
                $path,
                $this->retryAfter($response),
            );
            $this->recordError($apiException);

            throw $apiException;
        }

        $data = $response->json();

        return is_array($data) ? $data : [];
    }

    private function recordError(OzonApiException $exception): void
    {
        if (! $this->recordErrors) {
            return;
        }

        $this->recorder?->error(
            $exception->method ?: 'sync',
            null,
            $exception->status,
            $exception->getMessage(),
        );
    }

    private function retryAfter(Response $response): ?int
    {
        $value = $response->header('Retry-After');

        return is_numeric($value) ? max(1, (int) $value) : null;
    }
}
