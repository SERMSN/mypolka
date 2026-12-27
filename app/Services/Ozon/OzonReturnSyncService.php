<?php

namespace App\Services\Ozon;

use App\Models\MarketplaceReturn;
use App\Models\Order;
use App\Models\Seller;
use App\Models\SyncRun;
use App\Services\Sync\SyncRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Loads Ozon FBO/FBS returns and links them to the corresponding posting.
 */
class OzonReturnSyncService
{
    private const PAGE_SIZE = 500;

    /**
     * @return array{records: int, synced_at: string}
     */
    public function sync(Seller $store, ?SyncRecorder $recorder = null): array
    {
        if ($store->marketplace !== 'ozon' || $store->data_source !== 'ozon') {
            throw new OzonApiException(0, __('mypolka.stores.syncCatalog.unsupported'));
        }

        if (blank($store->client_id) || blank($store->api_key)) {
            throw new OzonApiException(0, __('mypolka.stores.connection.missingCredentials'));
        }

        $client = new OzonClient($store, null, $recorder);
        $lastRun = $recorder?->isReconciliation()
            ? null
            : SyncRun::query()
                ->where('seller_id', $store->id)
                ->where('type', 'returns')
                ->where('status', SyncRun::STATUS_SUCCESS)
                ->latest('finished_at')
                ->first();
        $lookback = max(1, (int) config('ozon.sync.types.returns.lookback_days', 365));
        $since = $lastRun?->finished_at !== null
            ? CarbonImmutable::instance($lastRun->finished_at)->subDay()
            : CarbonImmutable::now()->subDays($lookback)->startOfDay();
        $to = CarbonImmutable::now()->utc();
        $filters = [
            [
                'logistic_return_date' => [
                    'time_from' => $since->utc()->toIso8601String(),
                    'time_to' => $to->toIso8601String(),
                ],
            ],
        ];

        if ($lastRun !== null) {
            $filters[] = [
                'visual_status_change_moment' => [
                    'time_from' => $since->utc()->toIso8601String(),
                    'time_to' => $to->toIso8601String(),
                ],
            ];
        }

        $now = CarbonImmutable::now();
        $seen = [];
        $records = 0;
        $successfulCalls = 0;
        $firstException = null;

        foreach ($filters as $filter) {
            try {
                $lastId = 0;
                $pages = 0;

                do {
                    $result = $client->returns($filter, self::PAGE_SIZE, $lastId);
                    $page = $result['returns'];

                    foreach ($page as $return) {
                        if (! is_array($return)) {
                            continue;
                        }

                        $returnId = (string) ($return['id'] ?? '');

                        if ($returnId === '' || isset($seen[$returnId])) {
                            continue;
                        }

                        $this->upsertReturn($store, $return, $recorder, $now);
                        $seen[$returnId] = true;
                        $records++;
                    }

                    $lastId += count($page);
                    $recorder?->progress((string) $lastId, $records);
                    $pages++;

                    if ($page === []) {
                        break;
                    }
                } while ($result['has_next'] && $pages < 1000);

                $successfulCalls++;
            } catch (OzonApiException $exception) {
                $firstException ??= $exception;
            }
        }

        if ($successfulCalls === 0 && $firstException !== null) {
            throw $firstException;
        }

        return [
            'records' => $records,
            'synced_at' => $now->toDateTimeString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $return
     */
    private function upsertReturn(
        Seller $store,
        array $return,
        ?SyncRecorder $recorder,
        CarbonImmutable $now,
    ): void {
        $returnId = (string) ($return['id'] ?? '');

        if ($returnId === '') {
            return;
        }

        $postingNumber = isset($return['posting_number']) ? (string) $return['posting_number'] : null;
        $order = $postingNumber !== null && $postingNumber !== ''
            ? Order::query()
                ->where('seller_id', $store->id)
                ->where('marketplace', 'ozon')
                ->where('order_number', $postingNumber)
                ->first()
            : null;

        if ($order === null) {
            $recorder?->error(
                'v1/returns/list',
                $returnId,
                null,
                __('mypolka.sync.returnPostingMissing', ['posting' => $postingNumber ?: $returnId]),
            );
        }

        $product = is_array($return['product'] ?? null) ? $return['product'] : [];
        $quantity = max(1, (int) ($product['quantity'] ?? 1));
        $price = $this->money($product['price'] ?? null) ?? 0.0;
        $visual = is_array($return['visual']['status'] ?? null) ? $return['visual']['status'] : [];
        $storage = is_array($return['storage'] ?? null) ? $return['storage'] : [];
        $compensation = is_array($return['compensation_status']['status'] ?? null)
            ? $return['compensation_status']['status']
            : [];
        $logistic = is_array($return['logistic'] ?? null) ? $return['logistic'] : [];
        $data = [
            'seller_id' => $store->id,
            'marketplace' => 'ozon',
            'order_id' => $order?->getKey(),
            'external_return_id' => $returnId,
            'posting_number' => $postingNumber,
            'order_number' => isset($return['order_number']) ? (string) $return['order_number'] : null,
            'external_order_id' => isset($return['order_id']) ? (string) $return['order_id'] : null,
            'scheme' => isset($return['schema']) ? strtolower((string) $return['schema']) : null,
            'type' => isset($return['type']) ? (string) $return['type'] : null,
            'reason' => isset($return['return_reason_name']) ? (string) $return['return_reason_name'] : null,
            'status' => isset($visual['sys_name']) ? (string) $visual['sys_name'] : null,
            'status_label' => isset($visual['display_name']) ? (string) $visual['display_name'] : null,
            'return_date' => $this->date($logistic['return_date'] ?? null),
            'technical_return_at' => $this->date($logistic['technical_return_moment'] ?? null),
            'final_at' => $this->date($logistic['final_moment'] ?? null),
            'product_name' => isset($product['name']) ? (string) $product['name'] : null,
            'sku' => isset($product['sku']) ? (string) $product['sku'] : null,
            'offer_id' => isset($product['offer_id']) ? (string) $product['offer_id'] : null,
            'quantity' => $quantity,
            'amount' => round($price * $quantity, 2),
            'currency' => isset($product['price']['currency_code'])
                ? (string) $product['price']['currency_code']
                : ($store->currency_code ?: 'RUB'),
            'price_without_commission' => $this->money($product['price_without_commission'] ?? null),
            'commission_percent' => $this->number($product['commission_percent'] ?? null),
            'commission_amount' => $this->money($product['commission'] ?? null),
            'compensation_status_id' => isset($compensation['id']) ? (string) $compensation['id'] : null,
            'compensation_status' => isset($compensation['display_name'])
                ? (string) $compensation['display_name']
                : null,
            'compensation_changed_at' => $this->date(data_get($return, 'compensation_status.change_moment')),
            'storage_amount' => $this->money(data_get($storage, 'sum')),
            'storage_days' => isset($storage['days']) ? (int) $storage['days'] : null,
            'storage_tariffication_start' => $this->date($storage['tariffication_start_date'] ?? null),
            'utilization_amount' => $this->money($storage['utilization_sum'] ?? null),
            'place_id' => isset($return['place']['id']) ? (string) $return['place']['id'] : null,
            'place_name' => isset($return['place']['name']) ? (string) $return['place']['name'] : null,
            'target_place_id' => isset($return['target_place']['id'])
                ? (string) $return['target_place']['id']
                : null,
            'target_place_name' => isset($return['target_place']['name'])
                ? (string) $return['target_place']['name']
                : null,
            'raw_payload' => $return,
        ];

        DB::transaction(function () use ($data, $order, $return, $now): void {
            MarketplaceReturn::query()->updateOrCreate(
                [
                    'seller_id' => $data['seller_id'],
                    'marketplace' => 'ozon',
                    'external_return_id' => $data['external_return_id'],
                ],
                $data,
            );

            if ($order !== null && strtolower((string) ($return['type'] ?? '')) === 'fullreturn') {
                $order->forceFill([
                    'status' => 'returned',
                    'synced_at' => $now,
                ])->save();
            }
        });
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return CarbonImmutable::parse($value);
    }

    private function money(mixed $value): ?float
    {
        if (is_array($value)) {
            $value = $value['amount'] ?? $value['price'] ?? $value['value'] ?? null;
        }

        return $this->number($value);
    }

    private function number(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (float) $value : null;
    }
}
