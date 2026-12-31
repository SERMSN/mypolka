<?php

namespace App\Services\Cache;

/**
 * Maps a logical Laravel cache key to a human cache group and store ids.
 */
class CacheKeyClassifier
{
    /**
     * @return array{kind: string, store_ids: list<int>}
     */
    public function classify(string $key): array
    {
        if (str_starts_with($key, 'cabinet:read:v1:')) {
            return $this->classifyCabinetRead($key);
        }

        if (str_starts_with($key, 'ozon:performance:token:')) {
            return [
                'kind' => 'performance_token',
                'store_ids' => $this->positiveIds([explode(':', $key)[3] ?? null]),
            ];
        }

        if (str_starts_with($key, 'ozon:rate:')) {
            return [
                'kind' => 'rate_limit',
                'store_ids' => $this->positiveIds([explode(':', $key)[2] ?? null]),
            ];
        }

        if (str_starts_with($key, 'cabinet-report:last:')) {
            return [
                'kind' => 'reports',
                'store_ids' => $this->positiveIds([explode(':', $key)[2] ?? null]),
            ];
        }

        if ($key === 'admin.system.scheduler_last_run') {
            return ['kind' => 'scheduler', 'store_ids' => []];
        }

        return ['kind' => 'other', 'store_ids' => []];
    }

    /**
     * @return array{kind: string, store_ids: list<int>}
     */
    private function classifyCabinetRead(string $key): array
    {
        $tail = array_slice(explode(':', $key), 3);
        $head = $tail[0] ?? '';

        if ($head === 'version') {
            if (($tail[1] ?? null) === 'store') {
                return [
                    'kind' => 'service',
                    'store_ids' => $this->positiveIds([$tail[2] ?? null]),
                ];
            }

            return ['kind' => 'service', 'store_ids' => []];
        }

        if ($head === 'rows') {
            return [
                'kind' => $this->rowKind((string) ($tail[1] ?? '')),
                'store_ids' => $this->storeIdsAt($tail, 2),
            ];
        }

        if ($head === 'analytics') {
            $type = (string) ($tail[1] ?? '');

            return [
                'kind' => $type === 'stock_rows' ? 'stocks' : 'analytics',
                'store_ids' => $this->storeIdsAt($tail, 2),
            ];
        }

        if (in_array($head, ['overview', 'overview_core', 'overview_widgets', 'counters'], true)) {
            return [
                'kind' => $head === 'counters' ? 'counters' : 'overview',
                'store_ids' => $this->storeIdsAt($tail, 1),
            ];
        }

        return ['kind' => 'other', 'store_ids' => []];
    }

    private function rowKind(string $type): string
    {
        if (str_starts_with($type, 'report_insights_')) {
            return 'reports';
        }

        if (str_starts_with($type, 'unit_economics_')) {
            return 'unit_economics';
        }

        if (str_starts_with($type, 'product_card_')) {
            return 'product_cards';
        }

        if (str_ends_with($type, '_insights')) {
            return match (substr($type, 0, -9)) {
                'product' => 'products',
                'stock' => 'stocks',
                'price' => 'prices',
                'review' => 'reviews',
                'alert' => 'alerts',
                'finance' => 'finance',
                'advertising' => 'advertising',
                'order' => 'orders',
                default => 'other',
            };
        }

        return match ($type) {
            'product_rows' => 'products',
            'price_rows' => 'prices',
            'alerts', 'alerts_raw' => 'alerts',
            'finance_transactions' => 'finance',
            'advertising_rows' => 'advertising',
            'cost_history' => 'cost_history',
            'reviews' => 'reviews',
            'stock_rows' => 'stocks',
            default => 'other',
        };
    }

    /**
     * @param  list<string>  $tail
     * @return list<int>
     */
    private function storeIdsAt(array $tail, int $scopeIndex): array
    {
        if (! in_array($tail[$scopeIndex] ?? null, ['store', 'aggregate'], true)) {
            return [];
        }

        $value = (string) ($tail[$scopeIndex + 1] ?? '');

        if ($value === '' || $value === 'none') {
            return [];
        }

        return $this->positiveIds(explode('_', $value));
    }

    /**
     * @param  array<int, string|null>  $values
     * @return list<int>
     */
    private function positiveIds(array $values): array
    {
        $ids = [];

        foreach ($values as $value) {
            $id = (int) $value;

            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }
}
