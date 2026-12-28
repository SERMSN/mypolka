<?php

namespace App\Services\Cabinet;

use App\Models\ProductCost;
use App\Models\Seller;
use App\Support\Import\XlsxReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ProductCostService
{
    public function __construct(private readonly CabinetDataService $data) {}

    /**
     * @return list<array{0: int, 1: string, 2: string, 3: string, 4: string, 5: string, 6: string}>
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

        return array_map(fn (array $product): array => [
            $store->id,
            $product['sku'],
            $product['name'],
            (string) $store->store_name,
            $product['marketplace'],
            $product['cost'] !== null ? number_format((float) $product['cost'], 2, '.', '') : '',
            '',
        ], $products);
    }

    /**
     * @return array{rows: list<array{row: int, store_id: int, sku: string, name: string, cost: float}>, summary: array<string, mixed>}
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

            if (! isset($catalog[$sku])) {
                $issues[] = $this->issue($rowNumber, $sku, __('mypolka.costs.import.errors.unknown_sku'));

                continue;
            }

            $key = $normalizedStoreId.'|'.$sku;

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
            ];
        }

        return [
            'rows' => array_values($valid),
            'summary' => $this->summary($total, $issues, $store, $skipped),
        ];
    }

    /**
     * @param  list<array{store_id: int, sku: string, cost: float}>  $rows
     */
    public function apply(array $rows): int
    {
        $updated = 0;

        DB::transaction(function () use ($rows, &$updated): void {
            foreach ($rows as $row) {
                ProductCost::query()->updateOrCreate(
                    ['seller_id' => (int) $row['store_id'], 'sku' => (string) $row['sku']],
                    ['cost' => (float) $row['cost']],
                );

                $updated++;
            }
        });

        return $updated;
    }

    public function setCost(Seller $store, string $sku, float $cost): ProductCost
    {
        return ProductCost::query()->updateOrCreate(
            ['seller_id' => $store->id, 'sku' => $sku],
            ['cost' => $cost],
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
