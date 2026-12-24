<?php

namespace App\Services\Ozon;

use App\Models\Seller;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Minimal Seller API client. Additional methods are added as the Ozon
 * integration is rolled out.
 */
class OzonClient
{
    public function __construct(private readonly Seller $store) {}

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
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function post(string $path, array $payload = []): array
    {
        if (blank($this->store->client_id) || blank($this->store->api_key)) {
            throw new OzonApiException(0, 'Ozon credentials are not configured.');
        }

        $baseUrl = rtrim((string) config('ozon.seller_base_url'), '/');
        if ($baseUrl === '') {
            throw new OzonApiException(0, 'Ozon Seller API URL is not configured.');
        }

        try {
            $response = Http::withHeaders([
                'Client-Id' => (string) $this->store->client_id,
                'Api-Key' => (string) $this->store->api_key,
            ])
                ->acceptJson()
                ->asJson()
                ->timeout((int) config('ozon.timeout', 10))
                ->connectTimeout((int) config('ozon.connect_timeout', 5))
                ->post($baseUrl.$path, $payload === [] ? (object) [] : $payload);
        } catch (ConnectionException $exception) {
            throw new OzonApiException(0, $exception->getMessage());
        }

        if ($response->failed()) {
            $message = $response->json('message') ?? $response->json('error');
            if (! is_string($message) || trim($message) === '') {
                $message = trim($response->body());
            }

            throw new OzonApiException($response->status(), $message !== '' ? $message : 'Ozon API request failed.');
        }

        $data = $response->json();

        return is_array($data) ? $data : [];
    }
}
