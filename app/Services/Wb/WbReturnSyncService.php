<?php

namespace App\Services\Wb;

use App\Models\MarketplaceReturn;
use App\Models\Order;
use App\Models\Product;
use App\Models\Seller;
use App\Services\Sync\SyncRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Loads Wildberries buyer return claims and links them to orders.
 */
class WbReturnSyncService
{
    private const PAGE_SIZE = 200;

    /**
     * @return array{records: int, synced_at: string}
     */
    public function sync(Seller $store, ?SyncRecorder $recorder = null): array
    {
        if ($store->marketplace !== 'wildberries' || $store->data_source !== 'wb') {
            throw new WbApiException(0, __('mypolka.stores.syncCatalog.unsupported'));
        }

        if (blank($store->api_key)) {
            throw new WbApiException(0, __('mypolka.stores.connection.missingCredentials'));
        }

        $client = new WbClient($store, $recorder);
        $now = CarbonImmutable::now();
        $products = Product::query()
            ->where('seller_id', $store->id)
            ->where('marketplace', 'wildberries')
            ->get()
            ->keyBy(fn (Product $product): string => (string) ($product->sku ?: $product->external_product_id));

        $seen = [];
        $records = 0;

        foreach ([false, true] as $archive) {
            $offset = 0;
            $pages = 0;

            do {
                $claims = $client->claims($archive, self::PAGE_SIZE, $offset);

                foreach ($claims as $claim) {
                    if (! is_array($claim)) {
                        continue;
                    }

                    $claimId = (string) ($claim['id'] ?? '');

                    if ($claimId === '' || isset($seen[$claimId])) {
                        continue;
                    }

                    $this->upsertReturn($store, $claimId, $claim, $products, $now);
                    $seen[$claimId] = true;
                    $records++;
                }

                $count = count($claims);
                $offset += $count;
                $recorder?->progress((string) $offset, $records);
                $pages++;
            } while ($count === self::PAGE_SIZE && $pages < 1000);
        }

        return [
            'records' => $records,
            'synced_at' => $now->toDateTimeString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $claim
     * @param  \Illuminate\Support\Collection<string, Product>  $products
     */
    private function upsertReturn(
        Seller $store,
        string $claimId,
        array $claim,
        $products,
        CarbonImmutable $now,
    ): void {
        $srid = isset($claim['srid']) ? (string) $claim['srid'] : null;
        $srid = $srid !== '' ? $srid : null;
        $order = $srid !== null
            ? Order::query()
                ->where('seller_id', $store->id)
                ->where('marketplace', 'wildberries')
                ->where('order_number', $srid)
                ->first()
            : null;
        $sku = isset($claim['nm_id']) ? (string) $claim['nm_id'] : null;
        $product = $sku !== null ? $products->get($sku) : null;
        $status = $this->status($claim['status'] ?? null);

        $data = [
            'seller_id' => $store->id,
            'marketplace' => 'wildberries',
            'order_id' => $order?->getKey(),
            'external_return_id' => $claimId,
            'posting_number' => $srid,
            'order_number' => $srid,
            'external_order_id' => $srid,
            'scheme' => null,
            'type' => 'claim',
            'reason' => isset($claim['user_comment']) ? (string) $claim['user_comment'] : null,
            'status' => $status,
            'status_label' => $this->statusLabel($status),
            'return_date' => $this->date($claim['dt'] ?? null),
            'product_name' => isset($claim['imt_name']) ? (string) $claim['imt_name'] : $product?->name,
            'sku' => $sku,
            'offer_id' => $product?->offer_id,
            'quantity' => 1,
            'amount' => $this->number($claim['price'] ?? null) ?? 0.0,
            'currency' => $this->currency($claim['currency_code'] ?? null, $store),
            'raw_payload' => $claim,
        ];

        DB::transaction(function () use ($data): void {
            MarketplaceReturn::query()->updateOrCreate(
                [
                    'seller_id' => $data['seller_id'],
                    'marketplace' => 'wildberries',
                    'external_return_id' => $data['external_return_id'],
                ],
                $data,
            );
        });
    }

    private function status(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ((string) $value) {
            '0' => 'pending',
            '1' => 'rejected',
            '2' => 'approved',
            default => null,
        };
    }

    private function statusLabel(?string $status): ?string
    {
        return match ($status) {
            'pending' => 'На рассмотрении',
            'rejected' => 'Отклонено',
            'approved' => 'Одобрено',
            default => null,
        };
    }

    private function currency(mixed $value, Seller $store): string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return match ($value) {
            '643', 'RUB' => 'RUB',
            '840', 'USD' => 'USD',
            '978', 'EUR' => 'EUR',
            default => $store->currency_code ?: 'RUB',
        };
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if (is_numeric($value)) {
            return CarbonImmutable::createFromTimestamp((int) $value);
        }

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return CarbonImmutable::parse($value);
    }

    private function number(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (float) $value : null;
    }
}
