<?php

namespace App\Services\Wb;

use App\Models\Seller;
use App\Services\Cabinet\CabinetReadCache;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

/**
 * Checks Wildberries API access and stores token metadata on the store.
 */
class WbConnectionService
{
    /**
     * Token category bits, in the order Wildberries documents them.
     *
     * @var array<string, int>
     */
    private const CATEGORY_BITS = [
        'content' => 1,
        'analytics' => 2,
        'prices' => 3,
        'marketplace' => 4,
        'statistics' => 5,
        'promotion' => 6,
        'questions' => 7,
        'chat' => 9,
        'supplies' => 10,
        'returns' => 11,
        'documents' => 12,
        'finance' => 13,
        'users' => 16,
    ];

    public function __construct(private readonly CabinetReadCache $cache) {}

    /**
     * @return array{ok: bool, message: string}
     */
    public function check(Seller $store): array
    {
        if ($store->marketplace !== 'wildberries' || $store->data_source !== 'wb') {
            return ['ok' => false, 'message' => __('mypolka.stores.connection.unsupported')];
        }

        if (blank($store->api_key)) {
            $message = __('mypolka.stores.connection.missingCredentials');
            $this->markError($store, $message);

            return ['ok' => false, 'message' => $message];
        }

        try {
            $client = new WbClient($store);
            $client->ping();
            $info = $client->sellerInfo();
        } catch (WbApiException $exception) {
            $this->markError($store, $exception->getMessage() ?: __('mypolka.stores.connection.failed'));

            return ['ok' => false, 'message' => __('mypolka.stores.connection.failed')];
        } catch (Throwable $exception) {
            report($exception);
            $this->markError($store, __('mypolka.stores.connection.failed'));

            return ['ok' => false, 'message' => __('mypolka.stores.connection.failed')];
        }

        $payload = $this->decodeToken((string) $store->api_key);
        $expiresAt = null;
        $methods = [];

        if (is_array($payload)) {
            $exp = $payload['exp'] ?? null;

            if (is_numeric($exp)) {
                $expiresAt = Carbon::createFromTimestamp((int) $exp, 'UTC');
            }

            $mask = isset($payload['s']) && is_numeric($payload['s']) ? (int) $payload['s'] : 0;

            foreach (self::CATEGORY_BITS as $category => $bit) {
                if (($mask & (1 << $bit)) !== 0) {
                    $methods[] = $category;
                }
            }
        }

        $companyName = $info['name'] ?? null;
        $companyName = is_string($companyName) && trim($companyName) !== '' ? trim($companyName) : null;

        $store->forceFill([
            'connection_status' => 'connected',
            'connection_error' => null,
            'connection_checked_at' => now(),
            'store_name' => $companyName !== null
                ? Str::limit($companyName, 255, '')
                : $store->store_name,
            'ozon_company_name' => $companyName,
            'currency_code' => 'RUB',
            'api_key_expires_at' => $expiresAt,
            'api_methods' => $methods !== [] ? $methods : null,
            'roles_checked_at' => now(),
            'reviews_unavailable' => false,
            'reviews_unavailable_reason' => null,
        ])->save();

        $this->cache->invalidateStore($store->getKey());

        return [
            'ok' => true,
            'message' => __('mypolka.stores.connection.success'),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeToken(string $token): ?array
    {
        $parts = explode('.', $token);

        if (count($parts) !== 3) {
            return null;
        }

        $encoded = strtr($parts[1], ['-' => '+', '_' => '/']);
        $encoded .= str_repeat('=', (4 - strlen($encoded) % 4) % 4);
        $decoded = base64_decode($encoded, true);

        if ($decoded === false) {
            return null;
        }

        $payload = json_decode($decoded, true);

        return is_array($payload) ? $payload : null;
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
