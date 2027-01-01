<?php

namespace App\Services\Cabinet;

use App\Models\Seller;
use App\Services\Subscriptions\ProductAccessService;
use App\Support\Cabinet\CabinetPeriod;
use App\Support\Cabinet\FinanceType;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Cash-flow ledger derived from demo orders or synced finance accrual rows.
 */
class CabinetFinanceService
{
    /** @var array<int, list<array<string, mixed>>> */
    private array $transactions = [];

    public function __construct(
        private readonly CabinetDataService $data,
        private readonly ProductAccessService $products,
        private readonly CabinetReadCache $cache,
    ) {}

    /**
     * @return array{cards: list<array<string, mixed>>, donut: array<string, mixed>}
     */
    public function insights(Seller $seller, CabinetPeriod $period, ?string $marketplace = null): array
    {
        [$from, $to] = $period->range();
        $transactions = array_values(array_filter(
            $this->transactions($seller, $period),
            fn (array $row): bool => $row['occurred_at']->betweenIncluded($from, $to)
                && ($marketplace === null || $row['marketplace'] === $marketplace),
        ));

        $inflow = 0.0;
        $outflow = 0.0;
        $payouts = 0.0;
        $byType = [];

        foreach ($transactions as $row) {
            $amount = (float) $row['amount'];

            if ($amount >= 0) {
                $inflow += $amount;
            } else {
                $outflow += abs($amount);
            }

            if ($row['type'] === FinanceType::Payout->value) {
                $payouts += abs($amount);
            }

            $byType[$row['type']] = ($byType[$row['type']] ?? 0) + abs($amount);
        }

        $cards = [
            [
                'key' => 'inflow',
                'icon' => 'wallet',
                'label' => __('mypolka.cabinet.finance.cards.inflow'),
                'value' => Format::currency($inflow),
                'hint' => __('mypolka.cabinet.finance.cards.inflow_hint'),
                'tone' => 'green',
            ],
            [
                'key' => 'outflow',
                'icon' => 'receipt',
                'label' => __('mypolka.cabinet.finance.cards.outflow'),
                'value' => Format::currency($outflow),
                'hint' => __('mypolka.cabinet.finance.cards.outflow_hint'),
                'tone' => 'red',
            ],
            [
                'key' => 'payouts',
                'icon' => 'coins',
                'label' => __('mypolka.cabinet.finance.cards.payouts'),
                'value' => Format::currency($payouts),
                'hint' => __('mypolka.cabinet.finance.cards.payouts_hint'),
                'tone' => null,
            ],
            [
                'key' => 'operations',
                'icon' => 'list',
                'label' => __('mypolka.cabinet.finance.cards.operations'),
                'value' => Format::number(count($transactions)),
                'hint' => __('mypolka.cabinet.finance.cards.operations_hint'),
                'tone' => null,
            ],
        ];

        $segments = [];
        $labels = [];
        $series = [];
        $colors = [];
        $total = array_sum($byType);

        foreach (FinanceType::cases() as $type) {
            $value = $byType[$type->value] ?? 0.0;

            if ($value <= 0) {
                continue;
            }

            $labels[] = $type->label();
            $series[] = round($value, 2);
            $colors[] = $type->color();
            $segments[] = [
                'key' => $type->value,
                'label' => $type->label(),
                'value' => Format::currency($value),
                'raw' => round($value, 2),
                'percent' => $total > 0 ? round($value / $total * 100, 1) : 0.0,
                'percent_formatted' => Format::percent($total > 0 ? round($value / $total * 100, 1) : 0.0),
                'color' => $type->color(),
            ];
        }

        $byStore = [];

        foreach ($transactions as $row) {
            $storeId = (string) $row['account_id'];
            $byStore[$storeId] ??= [
                'key' => $storeId,
                'label' => $row['store'],
                'raw' => 0.0,
                'marketplace' => $row['marketplace'],
            ];
            $byStore[$storeId]['raw'] += abs((float) $row['amount']);
        }

        $storeItems = [];

        foreach ($byStore as $store) {
            $config = config('marketplaces.'.$store['marketplace']);
            $percent = $total > 0 ? round($store['raw'] / $total * 100, 1) : 0.0;
            $storeItems[] = [
                'key' => $store['key'],
                'label' => $store['label'],
                'value' => Format::currency($store['raw']),
                'raw' => round($store['raw'], 2),
                'percent' => $percent,
                'percent_formatted' => Format::percent($percent),
                'color' => $config['color'] ?? '#465FFF',
            ];
        }

        usort($storeItems, fn (array $a, array $b): int => $b['raw'] <=> $a['raw']);
        $storeItems = array_slice($storeItems, 0, 5);
        $detailsTitle = __('mypolka.cabinet.finance.details.title');
        $detailsSubtitle = __('mypolka.cabinet.finance.details.subtitle');
        $detailsItems = $storeItems;

        if (count($byStore) <= 1) {
            $operationItems = [];

            foreach (collect($transactions)->sortByDesc(
                static fn (array $transaction): float => abs((float) $transaction['amount']),
            )->take(5) as $transaction) {
                $type = FinanceType::from($transaction['type']);
                $amount = abs((float) $transaction['amount']);
                $percent = $total > 0 ? round($amount / $total * 100, 1) : 0.0;
                $operationItems[] = [
                    'key' => (string) $transaction['id'],
                    'label' => $type->label().' · '.Format::dayMonth($transaction['occurred_at']),
                    'value' => Format::currency($amount),
                    'raw' => round($amount, 2),
                    'percent' => $percent,
                    'percent_formatted' => Format::percent($percent),
                    'color' => $type->color(),
                ];
            }

            $detailsTitle = __('mypolka.cabinet.finance.details.operations_title');
            $detailsSubtitle = __('mypolka.cabinet.finance.details.operations_subtitle');
            $detailsItems = $operationItems;
        }

        return [
            'cards' => $cards,
            'donut' => [
                'title' => __('mypolka.cabinet.finance.donut_title'),
                'total' => Format::currency($total),
                'labels' => $labels,
                'series' => $series,
                'colors' => $colors,
                'segments' => $segments,
            ],
            'details' => [
                'title' => $detailsTitle,
                'subtitle' => $detailsSubtitle,
                'total' => Format::currency($total),
                'items' => $detailsItems,
                'empty' => __('mypolka.cabinet.finance.details.empty'),
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function transactions(Seller $seller, ?CabinetPeriod $period = null): array
    {
        $cacheKey = $seller->id.'|'.($period?->value ?? 'all').'|'.now()->toDateString();

        if (isset($this->transactions[$cacheKey])) {
            return $this->transactions[$cacheKey];
        }

        $build = fn (): array => $this->buildTransactions($seller, $period);

        if ($period === null) {
            return $this->transactions[$cacheKey] = $build();
        }

        return $this->transactions[$cacheKey] = $this->cache->rememberPeriodRows(
            'finance_transactions',
            $seller,
            $period,
            null,
            $build,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildTransactions(Seller $seller, ?CabinetPeriod $period): array
    {
        if ($this->data->realMarketplaces($seller) !== []) {
            return $this->realTransactions($seller, $period);
        }

        $accounts = $this->data->accounts($seller);
        $accountsByMarketplace = [];
        $accountById = [];

        foreach ($accounts as $account) {
            $accountsByMarketplace[$account['marketplace']][] = $account;
            $accountById[$account['id']] = $account;
        }

        $buckets = [];
        $now = now();

        foreach ($this->data->orders($seller) as $order) {
            if (! in_array($order->status, ['processing', 'shipped', 'delivered', 'returned'], true)) {
                continue;
            }

            $date = $order->ordered_at->toDateString();
            $total = (float) $order->total;
            $rate = $this->data->commissionRate($order->marketplace);
            $logistics = $this->data->logisticsCost($order->marketplace);

            foreach ($accountsByMarketplace[$order->marketplace] ?? [] as $account) {
                $weight = (float) $account['weight'];
                $key = $date.'|'.$account['id'];
                $bucket = $buckets[$key] ?? ['date' => $date, 'account_id' => $account['id'], 'amounts' => []];

                $bucket['amounts'][FinanceType::Sale->value] = ($bucket['amounts'][FinanceType::Sale->value] ?? 0.0) + $total * $weight;
                $bucket['amounts'][FinanceType::Commission->value] = ($bucket['amounts'][FinanceType::Commission->value] ?? 0.0) - round($total * $rate * $weight, 2);
                $bucket['amounts'][FinanceType::Logistics->value] = ($bucket['amounts'][FinanceType::Logistics->value] ?? 0.0) - $logistics * $weight;
                $bucket['amounts'][FinanceType::Storage->value] = ($bucket['amounts'][FinanceType::Storage->value] ?? 0.0) - round($total * (float) config('cabinet.finance.storage_rate', 0.01) * $weight, 2);

                if ($order->status === 'returned') {
                    $bucket['amounts'][FinanceType::Refund->value] = ($bucket['amounts'][FinanceType::Refund->value] ?? 0.0) - $total * $weight;
                }

                $buckets[$key] = $bucket;
            }
        }

        $monthly = [];

        foreach ($buckets as $bucket) {
            $month = substr($bucket['date'], 0, 7);
            $monthly[$bucket['account_id']][$month] = ($monthly[$bucket['account_id']][$month] ?? 0.0) + array_sum($bucket['amounts']);
        }

        foreach ($monthly as $accountId => $months) {
            foreach ($months as $month => $net) {
                $monthStart = CarbonImmutable::parse($month.'-01');

                $payoutDate = $monthStart->setDay(15)->setTime(10, 0);
                if ($payoutDate->lte($now) && $net > 0) {
                    $amount = -round($net * (float) config('cabinet.finance.payout_share', 0.55), 2);
                    $this->addBucketAmount($buckets, $payoutDate, $accountId, FinanceType::Payout, $amount);
                }

                $monthEnd = $monthStart->endOfMonth()->setTime(18, 0);
                if ($monthEnd->lte($now)) {
                    $seed = crc32('penalty|'.$seller->id.'|'.$accountId.'|'.$month);
                    if ($net > 0 && $seed % 3 === 0) {
                        $this->addBucketAmount($buckets, $monthEnd, $accountId, FinanceType::Penalty, -round($net * 0.002, 2));
                    }

                    $adjustmentSeed = crc32('adjustment|'.$seller->id.'|'.$accountId.'|'.$month);
                    if ($net !== 0.0 && $adjustmentSeed % 4 === 0) {
                        $amount = round($net * 0.001, 2) * (($adjustmentSeed % 2) === 0 ? 1 : -1);
                        $this->addBucketAmount($buckets, $monthEnd, $accountId, FinanceType::Adjustment, $amount);
                    }
                }
            }
        }

        $rows = [];

        foreach ($buckets as $bucket) {
            $account = $accountById[$bucket['account_id']] ?? null;

            if ($account === null) {
                continue;
            }

            foreach ($bucket['amounts'] as $typeValue => $amount) {
                if (abs($amount) < 0.005) {
                    continue;
                }

                $type = FinanceType::from($typeValue);
                $occurredAt = CarbonImmutable::parse($bucket['date'])->setTime(
                    $type === FinanceType::Payout ? 10 : ($type === FinanceType::Penalty ? 18 : ($type === FinanceType::Adjustment ? 19 : 12)),
                    0,
                );
                $prefix = match ($type) {
                    FinanceType::Sale => 'SALE',
                    FinanceType::Commission => 'COM',
                    FinanceType::Logistics => 'LOG',
                    FinanceType::Storage => 'STO',
                    FinanceType::Refund => 'REF',
                    FinanceType::Penalty => 'PEN',
                    FinanceType::Payout => 'PAY',
                    FinanceType::Adjustment => 'ADJ',
                    FinanceType::Acquiring => 'ACQ',
                    FinanceType::Other => 'OTH',
                };
                $document = sprintf('%s-%s-%s', $prefix, $occurredAt->format('Ymd'), $account['id']);

                $rows[] = [
                    'id' => $document,
                    'occurred_at' => $occurredAt,
                    'date' => $occurredAt->toDateString(),
                    'type' => $type->value,
                    'amount' => round($amount, 2),
                    'account_id' => $account['id'],
                    'store' => $account['name'],
                    'marketplace' => $account['marketplace'],
                    'document' => $document,
                ];
            }
        }

        usort($rows, fn (array $a, array $b): int => [$a['occurred_at'], $a['id']] <=> [$b['occurred_at'], $b['id']]);

        if ($period === null) {
            return $rows;
        }

        [$from, $to] = $period->range();

        return array_values(array_filter(
            $rows,
            fn (array $row): bool => $row['occurred_at']->betweenIncluded($from, $to),
        ));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function realTransactions(Seller $seller, ?CabinetPeriod $period = null): array
    {
        $marketplaces = $this->data->realMarketplaces($seller);
        $storeIds = $this->data->realStoreIds($seller);
        $stores = Seller::query()
            ->whereIn('id', $storeIds)
            ->get()
            ->keyBy('id');

        $accruals = DB::table('finance_accruals')
            ->whereIn('seller_id', $storeIds)
            ->whereIn('marketplace', $marketplaces)
            ->when($period !== null, function ($query) use ($period): void {
                [$from, $to] = $period->range();
                $query->whereBetween('accrual_date', [$from->toDateString(), $to->toDateString()]);
            })
            ->orderBy('accrual_date')
            ->orderBy('id')
            ->get([
                'id',
                'seller_id',
                'marketplace',
                'accrual_id',
                'accrual_date',
                'type_id',
                'type_name',
                'category',
                'amount',
                'sku',
            ]);
        $access = $this->products->forSeller($seller);

        if ($access->hasLocked()) {
            $accruals = $accruals->filter(function (object $accrual) use ($access): bool {
                if (! $accrual->sku) {
                    return true;
                }

                return $access->allows($accrual->marketplace.':'.$accrual->sku);
            })->values();
        }

        return $accruals
            ->map(function (object $accrual) use ($seller, $stores): array {
                $marketplace = (string) $accrual->marketplace;
                $config = config('marketplaces.'.$marketplace);
                $label = __($config['short_label'] ?? $config['label']);
                $occurredAt = CarbonImmutable::parse($accrual->accrual_date)->setTime(12, 0);
                $type = $this->financeTypeForAccrual($accrual);
                $store = $stores->get($accrual->seller_id);
                $storeName = $store !== null
                    ? $store->store_name.' · '.$label
                    : $seller->store_name.' · '.$label;
                $accountId = $marketplace.'-'.$accrual->seller_id;

                return [
                    'id' => $marketplace.'-accrual-'.$accrual->id,
                    'occurred_at' => $occurredAt,
                    'date' => $occurredAt->toDateString(),
                    'type' => $type->value,
                    'amount' => round((float) $accrual->amount, 2),
                    'account_id' => $accountId,
                    'store' => $storeName,
                    'marketplace' => $marketplace,
                    'document' => sprintf(
                        '%s-%s-%s',
                        $marketplace === 'ozon' ? 'OZON' : 'WB',
                        $accrual->accrual_id ?: $accrual->id,
                        $accrual->type_id ?? 0,
                    ),
                    'type_name' => $accrual->type_name,
                ];
            })
            ->values()
            ->all();
    }

    private function financeTypeForAccrual(object $accrual): FinanceType
    {
        if ((string) $accrual->marketplace === 'wildberries') {
            return FinanceType::fromWbType(
                $accrual->category ?? null,
                $accrual->type_name ?? null,
                $accrual->type_id ?? null,
            );
        }

        return FinanceType::fromOzonTypeId((int) ($accrual->type_id ?? 0));
    }

    /**
     * @param  array<string, array<string, mixed>>  $buckets
     */
    private function addBucketAmount(array &$buckets, CarbonImmutable $date, string $accountId, FinanceType $type, float $amount): void
    {
        if (abs($amount) < 0.005) {
            return;
        }

        $key = $date->toDateString().'|'.$accountId;
        $bucket = $buckets[$key] ?? ['date' => $date->toDateString(), 'account_id' => $accountId, 'amounts' => []];
        $bucket['amounts'][$type->value] = ($bucket['amounts'][$type->value] ?? 0.0) + $amount;
        $buckets[$key] = $bucket;
    }
}
