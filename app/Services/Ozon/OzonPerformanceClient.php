<?php

namespace App\Services\Ozon;

use App\Models\Seller;
use App\Services\Sync\SyncRecorder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Minimal Ozon Performance API client used to validate advertising access.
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
        $response = $this->request('GET', '/api/client/campaign', [], $this->token(), true);

        $campaigns = $response['list'] ?? [];

        return is_array($campaigns) ? array_values($campaigns) : [];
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
                ? $request->get($baseUrl.$path, $payload)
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

                return $this->request($method, $path, $payload, $this->token(true), false);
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

        $data = $response->json();

        return is_array($data) ? $data : [];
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
