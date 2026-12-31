<?php

namespace App\Services\Cabinet;

use App\Models\Order;
use App\Models\Seller;
use App\Services\Subscriptions\ProductAccessService;
use App\Support\Cabinet\CabinetPeriod;
use App\Support\Cabinet\FinanceType;
use App\Support\Cabinet\ReportType;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Report catalogue and export row builders for the seller cabinet.
 */
class CabinetReportService
{
    public function __construct(
        private readonly CabinetDataService $data,
        private readonly CabinetFinanceService $finance,
        private readonly ProductAccessService $products,
        private readonly CabinetReadCache $cache,
    ) {}

    /**
     * @return array{counts: array<string, int>, last_exports: array<string, string|null>, period_label: string, marketplace_label: string}
     */
    public function insights(Seller $seller, CabinetPeriod $period, ?string $marketplace = null): array
    {
        $lastExports = [];

        foreach (ReportType::cases() as $type) {
            $value = Cache::get($this->lastExportKey($seller, $type));
            $lastExports[$type->value] = $value
                ? Format::dateTime(CarbonImmutable::parse($value))
                : null;
        }

        $fingerprint = sha1((string) json_encode($lastExports));

        return $this->cache->rememberPeriodRows(
            'report_insights_'.$fingerprint,
            $seller,
            $period,
            $marketplace,
            function () use ($seller, $period, $marketplace, $lastExports): array {
                [$from, $to] = $period->range();
                $counts = [
                    ReportType::Orders->value => $this->ordersQuery($seller, $from, $to, $marketplace)->count(),
                    ReportType::Products->value => count($this->listings($seller, $marketplace)),
                    ReportType::Finance->value => count($this->financeRows($seller, $period, $marketplace)),
                ];

                return [
                    'counts' => $counts,
                    'last_exports' => $lastExports,
                    'period_label' => $period->label(),
                    'marketplace_label' => $marketplace
                        ? __(config('marketplaces.'.$marketplace.'.label'))
                        : __('mypolka.cabinet.filter.all'),
                ];
            },
        );
    }

    /**
     * @return array{header: list<string>, rows: iterable<int, array<int, string|int|float|null>>}
     */
    public function exportRows(Seller $seller, ReportType $type, CabinetPeriod $period, ?string $marketplace = null): array
    {
        [$from, $to] = $period->range();

        return match ($type) {
            ReportType::Orders => $this->orderRows($seller, $from, $to, $marketplace),
            ReportType::Products => $this->productRows($seller, $marketplace),
            ReportType::Finance => $this->financeExportRows($seller, $period, $marketplace),
        };
    }

    public function recordExport(Seller $seller, ReportType $type): void
    {
        Cache::put(
            $this->lastExportKey($seller, $type),
            now()->toIso8601String(),
            now()->addDays(30),
        );
    }

    /**
     * @return array{header: list<string>, rows: iterable<int, array<int, string|int|float|null>>}
     */
    private function orderRows(Seller $seller, CarbonImmutable $from, CarbonImmutable $to, ?string $marketplace): array
    {
        $query = $this->ordersQuery($seller, $from, $to, $marketplace)
            ->with('seller')
            ->orderByDesc('ordered_at');

        return [
            'header' => [
                __('mypolka.cabinet.reports.columns.order_number'),
                __('mypolka.cabinet.reports.columns.status'),
                __('mypolka.cabinet.reports.columns.date'),
                __('mypolka.cabinet.reports.columns.amount'),
                __('mypolka.cabinet.reports.columns.marketplace'),
                __('mypolka.cabinet.reports.columns.store'),
                __('mypolka.cabinet.reports.columns.customer'),
                __('mypolka.cabinet.reports.columns.items'),
            ],
            'rows' => (function () use ($query): \Generator {
                foreach ($query->lazy(500) as $order) {
                    yield [
                        (string) $order->order_number,
                        $order->statusLabel(),
                        Format::dateTime($order->ordered_at),
                        number_format((float) $order->total, 2, '.', ''),
                        $order->marketplaceLabel(),
                        (string) ($order->seller?->store_name ?? ''),
                        (string) $order->customer_name,
                        (int) $order->items_count,
                    ];
                }
            })(),
        ];
    }

    /**
     * @return array{header: list<string>, rows: iterable<int, array<int, string|int|float|null>>}
     */
    private function productRows(Seller $seller, ?string $marketplace): array
    {
        $listings = $this->listings($seller, $marketplace);
        uasort($listings, static fn (array $a, array $b): int => [$a['name'], $a['marketplace']] <=> [$b['name'], $b['marketplace']]);

        return [
            'header' => [
                __('mypolka.cabinet.reports.columns.sku'),
                __('mypolka.cabinet.reports.columns.product'),
                __('mypolka.cabinet.reports.columns.marketplace'),
                __('mypolka.cabinet.reports.columns.store'),
                __('mypolka.cabinet.reports.columns.price'),
                __('mypolka.cabinet.reports.columns.cost'),
                __('mypolka.cabinet.reports.columns.margin'),
                __('mypolka.cabinet.reports.columns.stock'),
                __('mypolka.cabinet.reports.columns.category'),
            ],
            'rows' => (function () use ($listings): \Generator {
                foreach ($listings as $listing) {
                    yield [
                        (string) $listing['sku'],
                        (string) $listing['name'],
                        (string) $listing['marketplace_label'],
                        (string) ($listing['account_name'] ?? ''),
                        number_format((float) $listing['price'], 2, '.', ''),
                        $listing['cost'] !== null ? number_format((float) $listing['cost'], 2, '.', '') : '',
                        $listing['margin'] !== null ? number_format((float) $listing['margin'], 2, '.', '') : '',
                        (int) $listing['available'],
                        (string) $listing['category'],
                    ];
                }
            })(),
        ];
    }

    /**
     * @return array{header: list<string>, rows: iterable<int, array<int, string|int|float|null>>}
     */
    private function financeExportRows(Seller $seller, CabinetPeriod $period, ?string $marketplace): array
    {
        $rows = $this->financeRows($seller, $period, $marketplace);

        return [
            'header' => [
                __('mypolka.cabinet.reports.columns.document'),
                __('mypolka.cabinet.reports.columns.date'),
                __('mypolka.cabinet.reports.columns.operation'),
                __('mypolka.cabinet.reports.columns.description'),
                __('mypolka.cabinet.reports.columns.amount'),
                __('mypolka.cabinet.reports.columns.store'),
                __('mypolka.cabinet.reports.columns.marketplace'),
            ],
            'rows' => (function () use ($rows): \Generator {
                foreach ($rows as $row) {
                    $type = FinanceType::from($row['type']);

                    yield [
                        (string) $row['document'],
                        Format::dateTime($row['occurred_at']),
                        $type->label(),
                        $type->description(),
                        number_format((float) $row['amount'], 2, '.', ''),
                        (string) $row['store'],
                        __(config('marketplaces.'.$row['marketplace'].'.label')),
                    ];
                }
            })(),
        ];
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<Order>
     */
    private function ordersQuery(Seller $seller, CarbonImmutable $from, CarbonImmutable $to, ?string $marketplace)
    {
        return $this->products->scopeOrderQuery(
            $seller->orderQuery()
                ->whereBetween('ordered_at', [$from, $to])
                ->when($marketplace !== null, fn ($query) => $query->where('marketplace', $marketplace)),
            $this->products->forSeller($seller),
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function listings(Seller $seller, ?string $marketplace): array
    {
        return array_filter(
            $this->data->catalog($seller),
            static fn (array $listing): bool => $marketplace === null || $listing['marketplace'] === $marketplace,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function financeRows(Seller $seller, CabinetPeriod $period, ?string $marketplace): array
    {
        return array_values(array_filter(
            $this->finance->transactions($seller, $period),
            static fn (array $row): bool => $marketplace === null || $row['marketplace'] === $marketplace,
        ));
    }

    private function lastExportKey(Seller $seller, ReportType $type): string
    {
        return 'cabinet-report:last:'.$seller->id.':'.$type->value;
    }
}
