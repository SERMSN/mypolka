<?php

namespace App\Services\Wb;

use App\Models\Seller;
use App\Services\Sync\SyncRecorder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Wildberries API client.
 *
 * Each Wildberries API category lives on its own host, so every call names
 * the API key from config('wb.base_urls.*'). Wildberries authenticates with
 * the raw JWT token in the Authorization header (no Bearer prefix).
 */
class WbClient
{
    public function __construct(
        private readonly Seller $store,
        private readonly ?SyncRecorder $recorder = null,
        private readonly bool $recordErrors = true,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function ping(): array
    {
        return $this->get('common', '/ping');
    }

    /**
     * @return array<string, mixed>
     */
    public function sellerInfo(): array
    {
        return $this->get('common', '/api/v1/seller-info');
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array{cards: list<array<string, mixed>>, cursor: array<string, mixed>}
     */
    public function cardsList(array $settings = []): array
    {
        $response = $this->post('content', '/content/v2/get/cards/list', [
            'settings' => $settings === [] ? (object) [] : $settings,
        ]);

        return [
            'cards' => is_array($response['cards'] ?? null) ? array_values($response['cards']) : [],
            'cursor' => is_array($response['cursor'] ?? null) ? $response['cursor'] : [],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function goodsPrices(int $limit = 1000, int $offset = 0, ?int $nmId = null): array
    {
        $query = [
            'limit' => max(1, $limit),
            'offset' => max(0, $offset),
        ];

        if ($nmId !== null) {
            $query['filterNmID'] = $nmId;
        }

        $response = $this->get('prices', '/api/v2/list/goods/filter', $query);

        return is_array($response['data']['listGoods'] ?? null)
            ? array_values($response['data']['listGoods'])
            : [];
    }

    /**
     * FBO stock report (Wildberries warehouses). Items use the "wb" schema:
     * nmId, chrtId, warehouseId, warehouseName, regionName, countryName,
     * quantity, inWayToClient, inWayFromClient.
     *
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    public function wbWarehouseStocks(array $payload = []): array
    {
        $response = $this->post('analytics', '/api/analytics/v1/stocks-report/wb-warehouses', $payload);

        return $this->stockItems($response);
    }

    /**
     * FBS stock report (seller warehouses). Items use the "seller" schema:
     * nmId, chrtId, warehouseId, warehouseName, regionName, countryName,
     * quantity.
     *
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    public function sellerWarehouseStocks(array $payload = []): array
    {
        $response = $this->post('analytics', '/api/analytics/v1/stocks-report/seller-warehouses', $payload);

        return $this->stockItems($response);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{orders: list<array<string, mixed>>, snapshotTime: string|null}
     */
    public function orderFeed(array $payload): array
    {
        $response = $this->post('analytics', '/api/analytics/v1/order-feed', $payload);

        return [
            'orders' => is_array($response['orders'] ?? null) ? array_values($response['orders']) : [],
            'snapshotTime' => isset($response['snapshotTime']) ? (string) $response['snapshotTime'] : null,
        ];
    }

    /**
     * @return array{orders: list<array<string, mixed>>, next: int}
     */
    public function fbsOrders(
        int $limit = 1000,
        int $next = 0,
        ?int $dateFrom = null,
        ?int $dateTo = null,
    ): array {
        $query = [
            'limit' => max(1, min(1000, $limit)),
            'next' => max(0, $next),
        ];

        if ($dateFrom !== null) {
            $query['dateFrom'] = $dateFrom;
        }

        if ($dateTo !== null) {
            $query['dateTo'] = $dateTo;
        }

        $response = $this->get('marketplace', '/api/v3/orders', $query);

        return [
            'orders' => is_array($response['orders'] ?? null) ? array_values($response['orders']) : [],
            'next' => (int) ($response['next'] ?? 0),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function claims(
        bool $archive = false,
        int $limit = 200,
        int $offset = 0,
        ?string $id = null,
        ?int $nmId = null,
    ): array {
        $query = [
            'is_archive' => $archive ? 'true' : 'false',
            'limit' => max(1, min(200, $limit)),
            'offset' => max(0, $offset),
        ];

        if ($id !== null && $id !== '') {
            $query['id'] = $id;
        }

        if ($nmId !== null) {
            $query['nm_id'] = $nmId;
        }

        $response = $this->get('returns', '/api/v1/claims', $query);

        return is_array($response['claims'] ?? null) ? array_values($response['claims']) : [];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    public function salesReports(array $payload): array
    {
        $response = $this->post('finance', '/api/finance/v1/sales-reports/list', $payload);

        return array_is_list($response) ? $response : [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function salesReportDetails(int $reportId, int $rrdId = 0, int $limit = 100000): array
    {
        $response = $this->post(
            'finance',
            '/api/finance/v1/sales-reports/detailed/'.$reportId,
            [
                'limit' => max(1, min(100000, $limit)),
                'rrdId' => max(0, $rrdId),
            ],
        );

        return array_is_list($response) ? $response : [];
    }

    /**
     * @return array<string, mixed>
     */
    public function accountBalance(): array
    {
        return $this->get('finance', '/api/v1/account/balance');
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array{adverts: list<array<string, mixed>>, next: string}
     */
    public function adverts(int $limit = 50, int $next = 0, array $extra = []): array
    {
        $query = array_merge($extra, [
            'limit' => max(1, min(50, $limit)),
        ]);

        if ($next > 0) {
            $query['next'] = $next;
        }

        $response = $this->get('promotion', '/api/advert/v3/adverts', $query);

        return [
            'adverts' => is_array($response['adverts'] ?? null) ? array_values($response['adverts']) : [],
            'next' => isset($response['next']) ? (string) $response['next'] : '',
        ];
    }

    /**
     * @param  list<int|string>  $ids
     * @return list<array<string, mixed>>
     */
    public function advertBudgets(array $ids): array
    {
        $response = $this->post('promotion', '/api/advert/v2/budget', [
            'advertIds' => array_values(array_map('intval', $ids)),
        ]);

        return is_array($response['adverts'] ?? null) ? array_values($response['adverts']) : [];
    }

    /**
     * @param  list<int|string>  $ids
     * @return list<array<string, mixed>>
     */
    public function fullStats(array $ids, string $beginDate, string $endDate): array
    {
        $response = $this->get('promotion', '/api/advert/v4/fullstats', [
            'advertIds' => implode(',', array_map('strval', $ids)),
            'beginDate' => $beginDate,
            'endDate' => $endDate,
        ]);

        return is_array($response['rows'] ?? null) ? array_values($response['rows']) : [];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{feedbacks: list<array<string, mixed>>, countUnanswered: int, countArchive: int}
     */
    public function feedbacks(bool $answered, int $take, int $skip, array $filters = []): array
    {
        $query = array_merge($filters, [
            'isAnswered' => $answered ? 'true' : 'false',
            'take' => max(1, min(5000, $take)),
            'skip' => max(0, $skip),
            'order' => 'dateDesc',
        ]);

        $response = $this->get('feedbacks', '/api/v1/feedbacks', $query);
        $data = is_array($response['data'] ?? null) ? $response['data'] : [];

        return [
            'feedbacks' => is_array($data['feedbacks'] ?? null) ? array_values($data['feedbacks']) : [],
            'countUnanswered' => (int) ($data['countUnanswered'] ?? 0),
            'countArchive' => (int) ($data['countArchive'] ?? 0),
        ];
    }

    /**
     * Reply to a feedback. Wildberries answers with 204 No Content.
     *
     * @return array<string, mixed>
     */
    public function feedbackAnswer(string $id, string $text): array
    {
        return $this->post('feedbacks', '/api/v1/feedbacks/answer', [
            'id' => $id,
            'text' => $text,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{items: list<array<string, mixed>>, sellerRating: array<string, mixed>, feedbackIncrease: array<string, mixed>}
     */
    public function itemRating(array $payload): array
    {
        $response = $this->post('analytics', '/api/analytics/v2/item-rating', $payload);
        $data = is_array($response['data'] ?? null) ? $response['data'] : [];

        return [
            'items' => is_array($data['items'] ?? null) ? array_values($data['items']) : [],
            'sellerRating' => is_array($data['sellerRating'] ?? null) ? $data['sellerRating'] : [],
            'feedbackIncrease' => is_array($data['feedbackIncrease'] ?? null)
                ? $data['feedbackIncrease']
                : [],
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function get(string $api, string $path, array $query = []): array
    {
        return $this->request('GET', $api, $path, $query);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function post(string $api, string $path, array $payload = []): array
    {
        return $this->request('POST', $api, $path, $payload);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function request(string $method, string $api, string $path, array $data): array
    {
        if (blank($this->store->api_key)) {
            $exception = new WbApiException(
                0,
                __('mypolka.stores.connection.missingCredentials'),
                $path,
            );
            $this->recordError($exception);

            throw $exception;
        }

        $baseUrl = rtrim((string) config('wb.base_urls.'.$api), '/');

        if ($baseUrl === '') {
            $exception = new WbApiException(
                0,
                __('mypolka.stores.connection.failed'),
                $path,
            );
            $this->recordError($exception);

            throw $exception;
        }

        $url = $baseUrl.'/'.ltrim($path, '/');

        try {
            $request = Http::withHeaders([
                'Authorization' => (string) $this->store->api_key,
            ])
                ->acceptJson()
                ->asJson()
                ->timeout((int) config('wb.timeout', 10))
                ->connectTimeout((int) config('wb.connect_timeout', 5));

            if (strtoupper($method) === 'GET') {
                $response = $request->get($url, $data);
            } else {
                $response = $request->post($url, $data === [] ? (object) [] : $data);
            }
        } catch (ConnectionException $exception) {
            $apiException = new WbApiException(0, $exception->getMessage(), $path);
            $this->recordError($apiException);

            throw $apiException;
        }

        if ($response->failed()) {
            $apiException = new WbApiException(
                $response->status(),
                $this->errorMessage($response),
                $path,
                $this->retryAfter($response),
            );
            $this->recordError($apiException);

            throw $apiException;
        }

        $decoded = $response->json();

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param  array<string, mixed>  $response
     * @return list<array<string, mixed>>
     */
    private function stockItems(array $response): array
    {
        $items = $response['data']['items'] ?? $response['items'] ?? [];

        return is_array($items) ? array_values($items) : [];
    }

    private function errorMessage(Response $response): string
    {
        foreach (['detail', 'message', 'errorText', 'title', 'error'] as $key) {
            $value = $response->json($key);

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        $body = trim($response->body());

        return $body !== '' ? $body : __('mypolka.stores.connection.failed');
    }

    private function recordError(WbApiException $exception): void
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
