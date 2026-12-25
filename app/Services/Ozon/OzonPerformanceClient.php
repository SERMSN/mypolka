<?php

namespace App\Services\Ozon;

use App\Models\Seller;
use App\Services\Sync\SyncRecorder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Ozon Performance API client: token, campaigns and asynchronous statistics reports.
 */
class OzonPerformanceClient
{
    public function __construct(
        private readonly Seller $store,
        private readonly ?OzonRequestLimiter $limiter = null,
        private readonly ?SyncRecorder $recorder = null,
    ) {}

    public function token(bool $forceRefresh = false): string
    {
        $cacheKey = self::tokenCacheKey($this->store);

        if (! $forceRefresh) {
            $cached = Cache::get($cacheKey);

            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        } else {
            Cache::forget($cacheKey);
        }

        $response = $this->request('POST', '/api/client/token', [
            'client_id' => $this->store->performance_client_id,
            'client_secret' => $this->store->performance_client_secret,
            'grant_type' => 'client_credentials',
        ]);

        $token = data_get($response, 'access_token');

        if (! is_string($token) || $token === '') {
            $exception = new OzonApiException(0, __('mypolka.ozon.performanceTokenMissing'), '/api/client/token');
            $this->recordError($exception);

            throw $exception;
        }

        $expiresIn = (int) data_get($response, 'expires_in', 1800);
        Cache::put($cacheKey, $token, now()->addSeconds(max(60, $expiresIn - 60)));

        return $token;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function campaigns(): array
    {
        $campaigns = [];
        $page = 1;
        $pageSize = 100;

        do {
            $query = $page === 1 ? [] : ['page' => $page, 'pageSize' => $pageSize];
            $response = $this->request('GET', '/api/client/campaign', $query, $this->token(), true);
            $list = is_array($response['list'] ?? null) ? array_values($response['list']) : [];

            $campaigns = array_merge($campaigns, $list);

            if (count($list) < $pageSize) {
                break;
            }

            $page++;
        } while ($page <= 100);

        return $campaigns;
    }

    /**
     * @param  list<string>  $campaigns
     */
    public function submitStatistics(
        array $campaigns,
        string $dateFrom,
        string $dateTo,
        string $groupBy = 'DATE',
    ): string {
        $response = $this->request('POST', '/api/client/statistics', [
            'campaigns' => array_values(array_map('strval', $campaigns)),
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'groupBy' => $groupBy,
        ], $this->token(), true);

        $uuid = data_get($response, 'UUID') ?? data_get($response, 'uuid');

        if (! is_string($uuid) || $uuid === '') {
            $exception = new OzonApiException(0, __('mypolka.ozon.reportUuidMissing'), '/api/client/statistics');
            $this->recordError($exception);

            throw $exception;
        }

        return $uuid;
    }

    /**
     * @return array<string, mixed>
     */
    public function statisticsStatus(string $uuid): array
    {
        return $this->request(
            'GET',
            '/api/client/statistics/'.rawurlencode($uuid),
            [],
            $this->token(),
            true,
        );
    }

    /**
     * @return array{body: string, content_type: string}
     */
    public function statisticsReport(string $link): array
    {
        $path = $link;

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            $baseUrl = rtrim((string) config('ozon.performance_base_url'), '/');

            if ($baseUrl !== '' && str_starts_with($path, $baseUrl)) {
                $path = substr($path, strlen($baseUrl));
            } else {
                $parts = parse_url($path);
                $path = (string) ($parts['path'] ?? '');
                if (isset($parts['query'])) {
                    $path .= '?'.$parts['query'];
                }
            }
        }

        $response = $this->send('GET', $path, [], $this->token(), true);

        return [
            'body' => $response->body(),
            'content_type' => (string) $response->header('Content-Type'),
        ];
    }

    public static function forgetToken(Seller $store): void
    {
        Cache::forget(self::tokenCacheKey($store));
    }

    private static function tokenCacheKey(Seller $store): string
    {
        return 'ozon:performance:token:'.$store->getKey();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function request(
        string $method,
        string $path,
        array $payload = [],
        ?string $token = null,
        bool $retryUnauthorized = false,
    ): array {
        $response = $this->send($method, $path, $payload, $token, $retryUnauthorized);
        $data = $response->json();

        return is_array($data) ? $data : [];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function send(
        string $method,
        string $path,
        array $payload = [],
        ?string $token = null,
        bool $retryUnauthorized = false,
    ): Response {
        if (blank($this->store->performance_client_id) || blank($this->store->performance_client_secret)) {
            $exception = new OzonApiException(0, __('mypolka.stores.connection.missingCredentials'), $path);
            $this->recordError($exception);

            throw $exception;
        }

        $baseUrl = rtrim((string) config('ozon.performance_base_url'), '/');
        if ($baseUrl === '') {
            $exception = new OzonApiException(0, __('mypolka.ozon.baseUrlMissing'), $path);
            $this->recordError($exception);

            throw $exception;
        }

        try {
            ($this->limiter ?? app(OzonRequestLimiter::class))->acquire($this->store, $path);

            $request = Http::acceptJson()
                ->asJson()
                ->timeout((int) config('ozon.timeout', 10))
                ->connectTimeout((int) config('ozon.connect_timeout', 5));

            if ($token !== null) {
                $request = $request->withToken($token);
            }

            $response = strtoupper($method) === 'GET'
                ? $request->get($baseUrl.$path, $payload === [] ? null : $payload)
                : $request->post($baseUrl.$path, $payload === [] ? (object) [] : $payload);
        } catch (OzonApiException $exception) {
            $this->recordError($exception);

            throw $exception;
        } catch (ConnectionException $exception) {
            $apiException = new OzonApiException(0, $exception->getMessage(), $path);
            $this->recordError($apiException);

            throw $apiException;
        }

        if ($response->failed()) {
            if ($response->status() === 401 && $token !== null && $retryUnauthorized) {
                self::forgetToken($this->store);

                return $this->send($method, $path, $payload, $this->token(true), false);
            }

            $message = $response->json('error') ?? $response->json('message');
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

        return $response;
    }

    private function recordError(OzonApiException $exception): void
    {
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
