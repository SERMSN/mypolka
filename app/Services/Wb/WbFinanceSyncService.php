<?php

namespace App\Services\Wb;

use App\Models\FinanceAccrual;
use App\Models\FinanceBalance;
use App\Models\Product;
use App\Models\Seller;
use App\Models\SyncRun;
use App\Services\Sync\SyncRecorder;
use Carbon\CarbonImmutable;

/**
 * Loads Wildberries sales reports, their component accruals and the balance.
 */
class WbFinanceSyncService
{
    private const REPORT_PAGE_SIZE = 1000;

    private const DETAIL_PAGE_SIZE = 100000;

    /**
     * Component fields mapped to the shared FinanceType values.
     *
     * @var array<string, string>
     */
    private const COMPONENTS = [
        'ppvzSalesCommission' => 'commission',
        'deliveryService' => 'logistics',
        'paidStorage' => 'storage',
        'acquiringFee' => 'acquiring',
        'penalty' => 'penalty',
        'deduction' => 'other',
        'additionalPayment' => 'other',
    ];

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
        $lookback = max(1, (int) config('wb.sync.types.finance.lookback_days', 30));
        $lastRun = $recorder?->isReconciliation()
            ? null
            : SyncRun::query()
                ->where('seller_id', $store->id)
                ->where('type', 'finance')
                ->where('status', SyncRun::STATUS_SUCCESS)
                ->latest('finished_at')
                ->first();
        $from = $lastRun?->finished_at !== null
            ? CarbonImmutable::instance($lastRun->finished_at)->subDays(2)->startOfDay()
            : $now->subDays($lookback)->startOfDay();
        $to = $now->startOfDay();

        if ($from->gt($to)) {
            $from = $to;
        }

        $reports = $client->salesReports([
            'dateFrom' => $from->toDateString(),
            'dateTo' => $to->toDateString(),
            'period' => 'daily',
            'limit' => self::REPORT_PAGE_SIZE,
        ]);

        $products = Product::query()
            ->where('seller_id', $store->id)
            ->where('marketplace', 'wildberries')
            ->get()
            ->keyBy(fn (Product $product): string => (string) ($product->sku ?: $product->external_product_id));
        $seenReports = [];
        $records = 0;

        foreach ($reports as $report) {
            if (! is_array($report)) {
                continue;
            }

            $reportId = (int) ($report['reportId'] ?? 0);

            if ($reportId <= 0 || isset($seenReports[$reportId])) {
                continue;
            }

            $seenReports[$reportId] = true;
            $fallbackDate = isset($report['dateFrom']) ? (string) $report['dateFrom'] : $to->toDateString();
            $rrdId = 0;
            $pages = 0;

            do {
                $rows = $client->salesReportDetails($reportId, $rrdId, self::DETAIL_PAGE_SIZE);
                $maxRrdId = $rrdId;

                foreach ($rows as $row) {
                    if (! is_array($row)) {
                        continue;
                    }

                    $rowRrdId = (int) ($row['rrdId'] ?? 0);
                    $maxRrdId = max($maxRrdId, $rowRrdId);
                    $records += $this->storeAccruals(
                        $store,
                        $reportId,
                        $row,
                        $fallbackDate,
                        $products,
                        $now,
                    );
                }

                $recorder?->progress(
                    $maxRrdId > 0 ? (string) $maxRrdId : null,
                    $records,
                );
                $pages++;

                if ($rows === [] || $maxRrdId <= $rrdId) {
                    break;
                }

                $rrdId = $maxRrdId;
            } while ($pages < 1000);
        }

        $balance = $client->accountBalance();
        $this->storeBalance($store, $from, $to, $balance, $now);
        $recorder?->progress(null, $records);

        return [
            'records' => $records,
            'synced_at' => $now->toDateTimeString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  \Illuminate\Support\Collection<string, Product>  $products
     */
    private function storeAccruals(
        Seller $store,
        int $reportId,
        array $row,
        string $fallbackDate,
        $products,
        CarbonImmutable $now,
    ): int {
        $rrdId = (int) ($row['rrdId'] ?? 0);
        $srid = isset($row['srid']) && $row['srid'] !== '' ? (string) $row['srid'] : null;
        $sku = isset($row['nmId']) && $row['nmId'] !== '' ? (string) $row['nmId'] : null;
        $product = $sku !== null ? $products->get($sku) : null;
        $accrualDate = $this->date($row['saleDt'] ?? null)
            ?? $this->date($row['rrDate'] ?? null)
            ?? $this->date($fallbackDate)
            ?? $now->startOfDay();
        $quantity = isset($row['quantity']) && is_numeric($row['quantity'])
            ? max(0, (int) $row['quantity'])
            : null;
        $sellerPrice = $this->number($row['retailPriceWithDisc'] ?? $row['retailPrice'] ?? null);
        $currency = isset($row['currency']) && is_string($row['currency']) && $row['currency'] !== ''
            ? $row['currency']
            : ($store->currency_code ?: 'RUB');
        $docTypeName = isset($row['docTypeName']) && is_scalar($row['docTypeName'])
            ? (string) $row['docTypeName']
            : null;
        $stored = 0;

        $retail = $this->number($row['retailAmount'] ?? null);

        if ($retail !== null && abs($retail) >= 0.0001) {
            $isReturn = ($docTypeName !== null
                    && (str_contains(mb_strtolower($docTypeName), 'возврат')
                        || str_contains(mb_strtolower($docTypeName), 'return')))
                || $retail < 0;
            $this->upsertAccrual($store, $reportId, $rrdId, 'retailAmount', $isReturn ? 'refund' : 'sale', $retail, [
                'accrual_date' => $accrualDate,
                'type_name' => $docTypeName ?: 'retailAmount',
                'posting_number' => $srid,
                'sku' => $sku,
                'product_name' => $this->productName($row, $product),
                'quantity' => $quantity,
                'seller_price' => $sellerPrice,
                'currency' => $currency,
                'raw_payload' => $row,
            ]);
            $stored++;
        }

        foreach (self::COMPONENTS as $field => $category) {
            $amount = $this->number($row[$field] ?? null);

            if ($amount === null || abs($amount) < 0.0001) {
                continue;
            }

            $this->upsertAccrual($store, $reportId, $rrdId, $field, $category, $amount, [
                'accrual_date' => $accrualDate,
                'type_name' => $field,
                'posting_number' => $srid,
                'sku' => $sku,
                'product_name' => $this->productName($row, $product),
                'quantity' => $quantity,
                'seller_price' => $sellerPrice,
                'currency' => $currency,
                'raw_payload' => $row,
            ]);
            $stored++;
        }

        return $stored;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function upsertAccrual(
        Seller $store,
        int $reportId,
        int $rrdId,
        string $field,
        string $category,
        float $amount,
        array $attributes,
    ): void {
        $key = 'wb:'.hash('sha256', $reportId.'|'.$rrdId.'|'.$field);

        FinanceAccrual::query()->updateOrCreate(
            [
                'seller_id' => $store->id,
                'marketplace' => 'wildberries',
                'external_key' => $key,
            ],
            [
                'accrual_id' => (string) $reportId,
                'accrual_date' => $attributes['accrual_date'],
                'type_id' => null,
                'type_name' => $attributes['type_name'],
                'amount' => round($amount, 2),
                'currency' => $attributes['currency'],
                'category' => $category,
                'unit_number' => null,
                'posting_number' => $attributes['posting_number'],
                'sku' => $attributes['sku'],
                'product_name' => $attributes['product_name'],
                'quantity' => $attributes['quantity'],
                'seller_price' => $attributes['seller_price'],
                'raw_payload' => $attributes['raw_payload'],
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function productName(array $row, ?Product $product): ?string
    {
        if (isset($row['title']) && is_scalar($row['title']) && (string) $row['title'] !== '') {
            return (string) $row['title'];
        }

        return $product?->name;
    }

    /**
     * @param  array<string, mixed>  $balance
     */
    private function storeBalance(
        Seller $store,
        CarbonImmutable $from,
        CarbonImmutable $to,
        array $balance,
        CarbonImmutable $now,
    ): void {
        $currency = $balance['currency'] ?? null;

        FinanceBalance::query()->updateOrCreate(
            [
                'seller_id' => $store->id,
                'marketplace' => 'wildberries',
                'date_from' => $from,
                'date_to' => $to,
            ],
            [
                'currency' => is_string($currency) && $currency !== ''
                    ? $currency
                    : ($store->currency_code ?: 'RUB'),
                'opening_balance' => 0.0,
                'closing_balance' => $this->number($balance['current'] ?? null) ?? 0.0,
                'accrued' => $this->number($balance['for_withdraw'] ?? null) ?? 0.0,
                'payments_total' => 0.0,
                'raw_payload' => $balance,
                'fetched_at' => $now,
            ],
        );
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
