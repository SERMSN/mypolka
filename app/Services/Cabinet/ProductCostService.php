<?php

namespace App\Services\Cabinet;

use App\Models\ProductCost;
use App\Models\Seller;
use App\Support\Import\XlsxReader;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ProductCostService
{
    public function __construct(
        private readonly CabinetDataService $data,
        private readonly CabinetReadCache $cache,
    ) {}

    /**
     * @return list<array{0: int, 1: string, 2: string, 3: string, 4: string, 5: string, 6: string, 7: string}>
     */
    public function templateRows(Seller $store, bool $onlyMissing = false): array
    {
        $products = [];

        foreach ($this->data->catalog($store) as $listing) {
            $sku = trim((string) ($listing['sku'] ?? ''));

            if ($sku === '') {
                continue;
            }

            if ($onlyMissing && $listing['cost'] !== null) {
                continue;
            }

            $marketplace = (string) ($listing['marketplace_label'] ?? '');

            if (! isset($products[$sku])) {
                $products[$sku] = [
                    'sku' => $sku,
                    'name' => (string) ($listing['name'] ?? ''),
                    'marketplace' => $marketplace,
                    'cost' => $listing['cost'],
                ];

                continue;
            }

            if ($marketplace !== '' && ! in_array($marketplace, explode(', ', $products[$sku]['marketplace']), true)) {
                $products[$sku]['marketplace'] = trim($products[$sku]['marketplace'].', '.$marketplace, ', ');
            }
        }

        usort($products, fn (array $left, array $right): int => [$left['name'], $left['sku']] <=> [$right['name'], $right['sku']]);

        $today = CarbonImmutable::today()->toDateString();

        return array_map(fn (array $product): array => [
            $store->id,
            $product['sku'],
            $product['name'],
            (string) $store->store_name,
            $product['marketplace'],
            $product['cost'] !== null ? number_format((float) $product['cost'], 2, '.', '') : '',
            '',
            $today,
        ], $products);
    }

    /**
     * @return array{rows: list<array{row: int, store_id: int, sku: string, name: string, cost: float, effective_from: string}>, summary: array<string, mixed>}
     */
    public function prepareImport(UploadedFile $file, Seller $store): array
    {
        try {
            $rows = XlsxReader::rows($file->getRealPath());
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages([
                'file' => __('mypolka.costs.import.errors.unreadable'),
            ]);
        }

        if (count($rows) <= 1) {
            return [
                'rows' => [],
                'summary' => $this->summary(0, [], $store),
            ];
        }

        $catalog = [];

        foreach ($this->data->catalog($store) as $listing) {
            $sku = trim((string) ($listing['sku'] ?? ''));

            if ($sku !== '') {
                $catalog[$sku] = true;
            }
        }

        $valid = [];
        $seen = [];
        $issues = [];
        $skipped = 0;
        $total = count($rows) - 1;

        foreach (array_slice($rows, 1) as $index => $row) {
            $rowNumber = $index + 2;
            $storeId = trim((string) ($row[0] ?? ''));
            $sku = trim((string) ($row[1] ?? ''));
            $name = trim((string) ($row[2] ?? ''));
            $costRaw = trim((string) ($row[6] ?? ''));
            $effectiveFromRaw = trim((string) ($row[7] ?? ''));

            if ($storeId === '' && $sku === '' && $costRaw === '') {
                continue;
            }

            if ($costRaw === '') {
                $skipped++;

                continue;
            }

            if ($sku === '') {
                $issues[] = $this->issue($rowNumber, $sku, __('mypolka.costs.import.errors.missing_sku'));

                continue;
            }

            $normalizedStoreId = $this->normalizeStoreId($storeId);

            if ($normalizedStoreId !== $store->id) {
                $issues[] = $this->issue($rowNumber, $sku, __('mypolka.costs.import.errors.store_mismatch'));

                continue;
            }

            $cost = $this->parseCost($costRaw);

            if ($cost === null) {
                $issues[] = $this->issue($rowNumber, $sku, __('mypolka.costs.import.errors.invalid_cost'));

                continue;
            }

            $effectiveFrom = $this->parseDate($effectiveFromRaw);

            if ($effectiveFrom === null) {
                $issues[] = $this->issue($rowNumber, $sku, __('mypolka.costs.import.errors.invalid_date'));

                continue;
            }

            if (! isset($catalog[$sku])) {
                $issues[] = $this->issue($rowNumber, $sku, __('mypolka.costs.import.errors.unknown_sku'));

                continue;
            }

            $key = $normalizedStoreId.'|'.$sku.'|'.$effectiveFrom;

            if (isset($seen[$key])) {
                $issues[] = $this->issue($rowNumber, $sku, __('mypolka.costs.import.errors.duplicate_sku'));
                $seen[$key] = true;
                unset($valid[$key]);

                continue;
            }

            $seen[$key] = true;
            $valid[$key] = [
                'row' => $rowNumber,
                'store_id' => $normalizedStoreId,
                'sku' => $sku,
                'name' => $name,
                'cost' => $cost,
                'effective_from' => $effectiveFrom,
            ];
        }

        return [
            'rows' => array_values($valid),
            'summary' => $this->summary($total, $issues, $store, $skipped),
        ];
    }

    /**
     * @param  list<array{store_id: int, sku: string, cost: float, effective_from: string}>  $rows
     */
    public function apply(array $rows): int
    {
        $updated = 0;

        DB::transaction(function () use ($rows, &$updated): void {
            foreach ($rows as $row) {
                ProductCost::query()->updateOrCreate(
                    [
                        'seller_id' => (int) $row['store_id'],
                        'sku' => (string) $row['sku'],
                        'effective_from' => (string) $row['effective_from'],
                    ],
                    ['cost' => (float) $row['cost']],
                );

                $updated++;
            }
        });

        $this->cache->invalidateStores(array_column($rows, 'store_id'));

        return $updated;
    }

    public function setCost(
        Seller $store,
        string $sku,
        float $cost,
        ?CarbonInterface $effectiveFrom = null,
    ): ProductCost {
        $effectiveDate = ($effectiveFrom !== null
            ? CarbonImmutable::parse($effectiveFrom)
            : CarbonImmutable::today())->toDateString();

        $entry = ProductCost::query()->updateOrCreate(
            [
                'seller_id' => $store->id,
                'sku' => $sku,
                'effective_from' => $effectiveDate,
            ],
            ['cost' => $cost],
        );

        $this->cache->invalidateStore($store->id);

        return $entry;
    }

    /**
     * @return list<array{
     *     id: int,
     *     sku: string,
     *     name: string,
     *     effective_from: string,
     *     cost: float,
     *     previous_cost: float|null,
     *     previous_effective_from: string|null,
     *     created_at: mixed,
     *     is_current: bool
     * }>
     */
    public function historyRows(Seller $store): array
    {
        return $this->cache->rememberCurrentRows(
            'cost_history',
            $store,
            null,
            function () use ($store): array {
                $names = [];

                foreach ($this->data->catalog($store) as $listing) {
                    $sku = trim((string) ($listing['sku'] ?? ''));

                    if ($sku !== '' && ! isset($names[$sku])) {
                        $names[$sku] = (string) ($listing['name'] ?? '');
                    }
                }

                $today = CarbonImmutable::today()->toDateString();
                $previous = [];
                $current = [];
                $rows = [];

                $costs = ProductCost::query()
                    ->where('seller_id', $store->id)
                    ->whereNotNull('effective_from')
                    ->orderBy('sku')
                    ->orderBy('effective_from')
                    ->orderBy('id')
                    ->get();

                foreach ($costs as $cost) {
                    $sku = (string) $cost->sku;
                    $effectiveFrom = $cost->effective_from->toDateString();
                    $previousCost = $previous[$sku] ?? null;

                    if ($effectiveFrom <= $today) {
                        $current[$sku] = $cost->id;
                    }

                    $rows[] = [
                        'id' => (int) $cost->id,
                        'sku' => $sku,
                        'name' => $names[$sku] ?? '—',
                        'effective_from' => $effectiveFrom,
                        'cost' => (float) $cost->cost,
                        'previous_cost' => $previousCost['cost'] ?? null,
                        'previous_effective_from' => $previousCost['effective_from'] ?? null,
                        'created_at' => $cost->created_at,
                        'is_current' => false,
                    ];

                    $previous[$sku] = ['cost' => (float) $cost->cost, 'effective_from' => $effectiveFrom];
                }

                foreach ($rows as &$row) {
                    $row['is_current'] = ($current[$row['sku']] ?? null) === $row['id'];
                }
                unset($row);

                usort($rows, fn (array $left, array $right): int => [
                    $right['effective_from'],
                    $right['id'],
                ] <=> [
                    $left['effective_from'],
                    $left['id'],
                ]);

                return $rows;
            },
        );
    }

    /**
     * @param  list<array{row: int, sku: string, message: string}>  $issues
     * @return array<string, mixed>
     */
    private function summary(int $total, array $issues, Seller $store, int $skipped = 0): array
    {
        return [
            'store_id' => $store->id,
            'store_name' => $store->store_name,
            'total' => $total,
            'skipped' => $skipped,
            'issue_count' => count($issues),
            'issues' => array_slice($issues, 0, 100),
        ];
    }

    /**
     * @return array{row: int, sku: string, message: string}
     */
    private function issue(int $row, string $sku, string $message): array
    {
        return ['row' => $row, 'sku' => $sku, 'message' => $message];
    }

    private function normalizeStoreId(string $storeId): int
    {
        if (is_numeric($storeId) && (float) $storeId === (float) (int) $storeId) {
            return (int) $storeId;
        }

        return 0;
    }

    private function parseDate(string $raw): ?string
    {
        $value = trim(str_replace("\xC2\xA0", ' ', $raw));

        if ($value === '') {
            return CarbonImmutable::today()->toDateString();
        }

        if (is_numeric($value) && (float) $value > 20000 && (float) $value < 80000) {
            return CarbonImmutable::create(1899, 12, 30, 0, 0, 0, 'UTC')
                ->addDays((int) $value)
                ->toDateString();
        }

        foreach (['Y-m-d', 'd.m.Y', 'd/m/Y', 'Y/m/d', 'd-m-Y'] as $format) {
            $date = CarbonImmutable::createFromFormat('!'.$format, $value, 'UTC');
            $errors = CarbonImmutable::getLastErrors();

            if ($date !== false
                && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
                && $date->format($format) === $value) {
                return $date->toDateString();
            }
        }

        return null;
    }

    private function parseCost(string $raw): ?float
    {
        $normalized = str_replace(
            [' ', "\xC2\xA0", '₽', 'руб.', 'руб'],
            '',
            trim($raw),
        );

        $comma = strrpos($normalized, ',');
        $dot = strrpos($normalized, '.');

        if ($comma !== false && $dot !== false) {
            if ($comma > $dot) {
                $normalized = str_replace('.', '', $normalized);
                $normalized = str_replace(',', '.', $normalized);
            } else {
                $normalized = str_replace(',', '', $normalized);
            }
        } elseif ($comma !== false) {
            $normalized = str_replace(',', '.', $normalized);
        }

        if (! is_numeric($normalized)) {
            return null;
        }

        $cost = (float) $normalized;

        if ($cost < 0 || $cost > 999999999999.99) {
            return null;
        }

        return round($cost, 2);
    }
}
