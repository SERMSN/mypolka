<?php

namespace App\Services\Ozon;

use App\Models\Seller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

class OzonConnectionService
{
    /**
     * @return array{ok: bool, message: string}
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

        $store->forceFill([
            'connection_status' => 'connected',
            'connection_error' => null,
            'connection_checked_at' => now(),
            'ozon_company_name' => data_get($info, 'company.name') ?? data_get($info, 'company.legal_name'),
            'currency_code' => data_get($info, 'company.currency'),
            'subscription_type' => data_get($info, 'subscription.type'),
            'api_key_expires_at' => $expiresAt,
        ])->save();

        return ['ok' => true, 'message' => __('mypolka.stores.connection.success')];
    }

    private function markError(Seller $store, string $message): void
    {
        $store->forceFill([
            'connection_status' => 'error',
            'connection_error' => Str::limit($message, 1000),
            'connection_checked_at' => now(),
        ])->save();
    }
}
