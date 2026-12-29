<?php

namespace App\Support\Subscriptions;

/**
 * Product-level visibility for the current subscription limit.
 */
class ProductAccess
{
    /** @var array<string, true> */
    private array $allowedMap;

    /**
     * @param  list<string>  $allowedIds
     */
    public function __construct(
        public readonly array $allowedIds,
        public readonly int $totalProducts,
        public readonly ?int $limit,
        public readonly bool $expired,
    ) {
        $this->allowedMap = array_fill_keys($allowedIds, true);
    }

    public static function unlimited(): self
    {
        return new self([], 0, null, false);
    }

    public function allows(string $listingId): bool
    {
        return $this->limit === null || isset($this->allowedMap[$listingId]);
    }

    public function allowedCount(): int
    {
        return count($this->allowedIds);
    }

    public function hasLocked(): bool
    {
        return $this->totalProducts > $this->allowedCount();
    }

    public function lockedCount(): int
    {
        return max(0, $this->totalProducts - $this->allowedCount());
    }

    /**
     * @return array{allowed_count: int, locked_count: int, total_products: int}
     */
    public function tableMeta(int $fallbackTotal): array
    {
        return [
            'allowed_count' => $this->allowedCount(),
            'locked_count' => $this->lockedCount(),
            'total_products' => $this->totalProducts > 0 ? $this->totalProducts : $fallbackTotal,
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public function allowedSkusByMarketplace(): array
    {
        $result = [];

        foreach ($this->allowedIds as $listingId) {
            [$marketplace, $sku] = array_pad(explode(':', $listingId, 2), 2, '');

            if ($marketplace === '' || $sku === '') {
                continue;
            }

            $result[$marketplace][] = $sku;
        }

        foreach ($result as &$skus) {
            $skus = array_values(array_unique($skus));
        }
        unset($skus);

        return $result;
    }
}
