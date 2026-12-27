<?php

namespace App\Services\Ozon;

use App\Models\FinanceAccrual;
use App\Models\FinanceAccrualType;
use App\Models\FinanceBalance;
use App\Models\Product;
use App\Models\Seller;
use App\Models\SyncRun;
use App\Services\Sync\SyncRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Loads Ozon accrual types, daily accruals, posting accruals and balance.
 */
class OzonFinanceSyncService
{
    private const POSTING_BATCH_SIZE = 100;

    /** @var array<string, int> */
    private array $keyOccurrences = [];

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
        $this->keyOccurrences = [];
        $types = $this->ensureTypes($client);
        $lastRun = $recorder?->isReconciliation()
            ? null
            : SyncRun::query()
                ->where('seller_id', $store->id)
                ->where('type', 'finance')
                ->where('status', SyncRun::STATUS_SUCCESS)
                ->latest('finished_at')
                ->first();
        $lookback = max(1, (int) config('ozon.sync.types.finance.lookback_days', 30));
        $from = $lastRun?->finished_at !== null
            ? CarbonImmutable::instance($lastRun->finished_at)->subDays(2)->startOfDay()
            : CarbonImmutable::now()->subDays($lookback)->startOfDay();
        $to = CarbonImmutable::now()->startOfDay();

        if ($from->gt($to)) {
            $from = $to;
        }

        $postings = [];
        $nonItems = [];
        $records = 0;

        for ($date = $from; $date->lte($to); $date = $date->addDay()) {
            $accruals = $client->financeAccrualsByDay($date->toDateString());

            foreach ($accruals as $accrual) {
                if (! is_array($accrual)) {
                    continue;
                }

                $category = strtoupper((string) ($accrual['accrued_category'] ?? ''));

                if ($category === 'POSTING') {
                    $postingNumber = (string) ($accrual['unit_number'] ?? '');

                    if ($postingNumber !== '') {
                        $postings[$postingNumber] = $accrual;
                    }

                    continue;
                }

                $nonItems[] = $accrual;
            }

            $recorder?->progress($date->toDateString(), $records);
        }

        $products = Product::query()
            ->where('seller_id', $store->id)
            ->where('marketplace', 'ozon')
            ->get();
        $productNames = $products
            ->filter(fn (Product $product): bool => filled($product->sku))
            ->keyBy(fn (Product $product): string => (string) $product->sku)
            ->map(fn (Product $product): string => (string) $product->name);

        $postingNumbers = array_keys($postings);
        $returnedPostingNumbers = [];

        foreach (array_chunk($postingNumbers, self::POSTING_BATCH_SIZE) as $batch) {
            foreach ($client->financeAccrualsByPostings($batch) as $postingAccrual) {
                if (! is_array($postingAccrual)) {
                    continue;
                }

                $postingNumber = (string) ($postingAccrual['posting_number'] ?? '');

                if ($postingNumber === '') {
                    continue;
                }

                $returnedPostingNumbers[$postingNumber] = true;
                $group = $postings[$postingNumber] ?? [];
                $groupAccrualId = isset($group['accrual_id']) ? (string) $group['accrual_id'] : null;

                foreach ($postingAccrual['accruals'] ?? [] as $row) {
                    if (! is_array($row)) {
                        continue;
                    }

                    $typeId = isset($row['type_id']) ? (int) $row['type_id'] : null;
                    $sku = isset($row['sku']) ? (string) $row['sku'] : null;
                    $quantity = isset($row['quantity']) ? (int) $row['quantity'] : null;
                    $sellerPrice = $this->money($row['seller_price'] ?? null);
                    $amount = $this->money($row['accrued'] ?? null) ?? 0.0;
                    $accrualDate = (string) ($row['accrual_date'] ?? ($group['date'] ?? ''));
                    $baseKey = implode('|', [
                        'posting',
                        $postingNumber,
                        $groupAccrualId ?? '',
                        $accrualDate,
                        (string) $typeId,
                        $sku ?? '',
                        (string) $quantity,
                        (string) ($sellerPrice ?? ''),
                        (string) $amount,
                    ]);
                    $key = $this->uniqueKey($baseKey);

                    FinanceAccrual::query()->updateOrCreate(
                        [
                            'seller_id' => $store->id,
                            'marketplace' => 'ozon',
                            'external_key' => $key,
                        ],
                        [
                            'accrual_id' => $groupAccrualId,
                            'accrual_date' => $accrualDate,
                            'type_id' => $typeId,
                            'type_name' => $typeId !== null
                                ? $types->get((string) $typeId)?->name
                                : null,
                            'amount' => $amount,
                            'currency' => $this->currency($row['accrued'] ?? null, $store),
                            'category' => 'POSTING',
                            'unit_number' => $postingNumber,
                            'posting_number' => $postingNumber,
                            'sku' => $sku,
                            'product_name' => $sku !== null ? $productNames->get($sku) : null,
                            'quantity' => $quantity,
                            'seller_price' => $sellerPrice,
                            'raw_payload' => $row,
                        ],
                    );
                    $records++;
                }
            }

            $recorder?->progress(null, $records);
        }

        foreach ($postingNumbers as $postingNumber) {
            if (! isset($returnedPostingNumbers[$postingNumber])) {
                $recorder?->error(
                    'v1/finance/accrual/postings',
                    $postingNumber,
                    null,
                    __('mypolka.sync.financePostingMissing', ['posting' => $postingNumber]),
                );
            }
        }

        foreach ($nonItems as $group) {
            $fee = is_array($group['non_item_fee'] ?? null) ? $group['non_item_fee'] : [];
            $typeId = isset($fee['type_id']) ? (int) $fee['type_id'] : null;
            $accrualDate = (string) ($group['date'] ?? '');
            $unitNumber = isset($group['unit_number']) ? (string) $group['unit_number'] : null;
            $amount = $this->money($fee['accrued'] ?? null)
                ?? $this->money($group['total_amount'] ?? null)
                ?? 0.0;
            $baseKey = implode('|', [
                'non_item',
                (string) ($group['accrual_id'] ?? ''),
                (string) $typeId,
                $unitNumber ?? '',
                $accrualDate,
                (string) $amount,
            ]);
            $key = $this->uniqueKey($baseKey);

            FinanceAccrual::query()->updateOrCreate(
                [
                    'seller_id' => $store->id,
                    'marketplace' => 'ozon',
                    'external_key' => $key,
                ],
                [
                    'accrual_id' => isset($group['accrual_id']) ? (string) $group['accrual_id'] : null,
                    'accrual_date' => $accrualDate,
                    'type_id' => $typeId,
                    'type_name' => $typeId !== null
                        ? $types->get((string) $typeId)?->name
                        : null,
                    'amount' => $amount,
                    'currency' => $this->currency($fee['accrued'] ?? null, $store),
                    'category' => 'NON_ITEM',
                    'unit_number' => $unitNumber,
                    'posting_number' => null,
                    'sku' => null,
                    'product_name' => null,
                    'quantity' => null,
                    'seller_price' => null,
                    'raw_payload' => $group,
                ],
            );
            $records++;
        }

        $balance = $client->financeBalance($from->toDateString(), $to->toDateString());
        $this->storeBalance($store, $from, $to, $balance);
        $recorder?->progress(null, $records);

        return [
            'records' => $records,
            'synced_at' => CarbonImmutable::now()->toDateTimeString(),
        ];
    }

    /**
     * @return Collection<string, FinanceAccrualType>
     */
    private function ensureTypes(OzonClient $client): Collection
    {
        $ttl = max(1, (int) config('ozon.sync.types.finance.types_ttl_minutes', 1440));
        $latest = FinanceAccrualType::query()
            ->where('marketplace', 'ozon')
            ->max('synced_at');
        $stale = $latest === null
            || CarbonImmutable::parse($latest)->lt(CarbonImmutable::now()->subMinutes($ttl));

        if ($stale) {
            $types = $client->financeAccrualTypes();
            $seen = [];

            foreach ($types as $type) {
                if (! is_array($type)) {
                    continue;
                }

                $typeId = isset($type['id']) ? (string) $type['id'] : '';

                if ($typeId === '') {
                    continue;
                }

                FinanceAccrualType::query()->updateOrCreate(
                    [
                        'marketplace' => 'ozon',
                        'external_type_id' => $typeId,
                    ],
                    [
                        'name' => isset($type['name']) ? (string) $type['name'] : $typeId,
                        'description' => isset($type['description']) ? (string) $type['description'] : null,
                        'synced_at' => CarbonImmutable::now(),
                    ],
                );
                $seen[] = $typeId;
            }

            if ($seen !== []) {
                FinanceAccrualType::query()
                    ->where('marketplace', 'ozon')
                    ->whereNotIn('external_type_id', $seen)
                    ->delete();
            }
        }

        return FinanceAccrualType::query()
            ->where('marketplace', 'ozon')
            ->get()
            ->keyBy(fn (FinanceAccrualType $type): string => (string) $type->external_type_id);
    }

    /**
     * @param  array<string, mixed>  $balance
     */
    private function storeBalance(
        Seller $store,
        CarbonImmutable $from,
        CarbonImmutable $to,
        array $balance,
    ): void {
        $payments = is_array($balance['total']['payments'] ?? null)
            ? $balance['total']['payments']
            : [];
        $paymentsTotal = 0.0;

        foreach ($payments as $payment) {
            $paymentsTotal += $this->money($payment) ?? 0.0;
        }

        FinanceBalance::query()->updateOrCreate(
            [
                'seller_id' => $store->id,
                'marketplace' => 'ozon',
                'date_from' => $from,
                'date_to' => $to,
            ],
            [
                'currency' => (string) data_get(
                    $balance,
                    'total.closing_balance.currency_code',
                    $store->currency_code ?: 'RUB',
                ),
                'opening_balance' => $this->money(data_get($balance, 'total.opening_balance')),
                'closing_balance' => $this->money(data_get($balance, 'total.closing_balance')),
                'accrued' => $this->money(data_get($balance, 'total.accrued')),
                'payments_total' => round($paymentsTotal, 2),
                'raw_payload' => $balance,
                'fetched_at' => CarbonImmutable::now(),
            ],
        );
    }

    private function uniqueKey(string $base): string
    {
        $hash = hash('sha256', $base);
        $occurrence = $this->keyOccurrences[$hash] ?? 0;
        $this->keyOccurrences[$hash] = $occurrence + 1;

        return 'ozon:'.$hash.($occurrence > 0 ? ':'.$occurrence : '');
    }

    private function currency(mixed $value, Seller $store): string
    {
        if (is_array($value) && isset($value['currency'])) {
            return (string) $value['currency'];
        }

        if (is_array($value) && isset($value['currency_code'])) {
            return (string) $value['currency_code'];
        }

        return $store->currency_code ?: 'RUB';
    }

    private function money(mixed $value): ?float
    {
        if (is_array($value)) {
            $value = $value['amount'] ?? $value['price'] ?? $value['value'] ?? null;
        }

        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (float) $value : null;
    }
}
