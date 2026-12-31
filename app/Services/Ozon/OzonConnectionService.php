<?php

namespace App\Services\Ozon;

use App\Models\Seller;
use App\Services\Cabinet\CabinetReadCache;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

class OzonConnectionService
{
    public function __construct(private readonly CabinetReadCache $cache) {}

    /**
     * @return array{ok: bool, message: string, performance_ok?: bool|null}
     */
    public function check(Seller $store): array
    {
        if ($store->marketplace !== 'ozon' || $store->data_source !== 'ozon') {
            return ['ok' => false, 'message' => __('mypolka.stores.connection.unsupported')];
        }

        if (blank($store->client_id) || blank($store->api_key)) {
            $message = __('mypolka.stores.connection.missingCredentials');
            $this->markError($store, $message);

            return ['ok' => false, 'message' => $message];
        }

        try {
            $client = new OzonClient($store);
            $roles = $client->roles();
            $info = $client->sellerInfo();
        } catch (OzonApiException $exception) {
            $this->markError($store, $exception->getMessage() ?: __('mypolka.stores.connection.failed'));

            return ['ok' => false, 'message' => __('mypolka.stores.connection.failed')];
        } catch (Throwable $exception) {
            report($exception);
            $this->markError($store, __('mypolka.stores.connection.failed'));

            return ['ok' => false, 'message' => __('mypolka.stores.connection.failed')];
        }

        $expiresAt = data_get($roles, 'expires_at');
        $expiresAt = is_string($expiresAt) && $expiresAt !== '' ? Carbon::parse($expiresAt) : null;
        $methods = collect(data_get($roles, 'roles', []))
            ->flatMap(fn ($role): array => is_array($role['methods'] ?? null) ? $role['methods'] : [])
            ->filter(fn ($method): bool => is_string($method) && $method !== '')
            ->map(fn (string $method): string => str_starts_with($method, '/') ? $method : '/'.$method)
            ->unique()
            ->values()
            ->all();

        $companyName = data_get($info, 'company.name') ?? data_get($info, 'company.legal_name');

        $store->forceFill([
            'connection_status' => 'connected',
            'connection_error' => null,
            'connection_checked_at' => now(),
            'store_name' => filled($companyName) ? Str::limit((string) $companyName, 255, '') : $store->store_name,
            'ozon_company_name' => $companyName,
            'currency_code' => data_get($info, 'company.currency'),
            'subscription_type' => data_get($info, 'subscription.type'),
            'api_key_expires_at' => $expiresAt,
            'api_methods' => $methods !== [] ? $methods : null,
            'roles_checked_at' => now(),
        ])->save();

        $performanceOk = $this->checkPerformance($store);
        $this->cache->invalidateStore($store->getKey());

        return [
            'ok' => true,
            'message' => __('mypolka.stores.connection.success'),
            'performance_ok' => $performanceOk,
        ];
    }

    private function checkPerformance(Seller $store): ?bool
    {
        if (! $store->hasPerformanceCredentials()) {
            $store->forceFill([
                'performance_connection_status' => 'unchecked',
                'performance_connection_error' => null,
                'performance_checked_at' => null,
            ])->save();

            return null;
        }

        try {
            (new OzonPerformanceClient($store))->campaigns();
        } catch (OzonApiException $exception) {
            $store->forceFill([
                'performance_connection_status' => 'error',
                'performance_connection_error' => Str::limit($exception->getMessage(), 1000),
                'performance_checked_at' => now(),
            ])->save();

            return false;
        } catch (Throwable $exception) {
            report($exception);
            $store->forceFill([
                'performance_connection_status' => 'error',
                'performance_connection_error' => Str::limit(__('mypolka.stores.connection.failed'), 1000),
                'performance_checked_at' => now(),
            ])->save();

            return false;
        }

        $store->forceFill([
            'performance_connection_status' => 'connected',
            'performance_connection_error' => null,
            'performance_checked_at' => now(),
        ])->save();

        return true;
    }

    private function markError(Seller $store, string $message): void
    {
        $store->forceFill([
            'connection_status' => 'error',
            'connection_error' => Str::limit($message, 1000),
            'connection_checked_at' => now(),
        ])->save();

        $this->cache->invalidateStore($store->getKey());
    }
}
