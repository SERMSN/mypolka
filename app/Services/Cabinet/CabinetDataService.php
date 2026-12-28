<?php

namespace App\Services\Cabinet;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCost;
use App\Models\ProductStockSnapshot;
use App\Models\Seller;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Per-seller demo dataset for the parts of the cabinet that have no database
 * tables of their own yet (marketplace listings, stores, warehouses, stock and
 * finance metadata). The data is deterministic for a seller so every cabinet
 * gets its own stable view.
 */
class CabinetDataService
{
    private const CATEGORY_BY_SKU = [
        'MUG-350' => 'home',
        'TMG-450' => 'home',
        'AUD-PRO' => 'electronics',
        'PHN-CSE' => 'electronics',
        'HDY-001' => 'apparel',
        'LMP-101' => 'home',
        'KSC-001' => 'home',
        'SKN-SET' => 'beauty',
        'YGA-MAT' => 'sport',
        'BAG-20L' => 'accessories',
    ];

    private const BRAND_BY_SKU = [
        'MUG-350' => 'Nordic Home',
        'TMG-450' => 'Nordic Home',
        'AUD-PRO' => 'SoundLine',
        'HDY-001' => 'Northwear',
        'LMP-101' => 'Lumio',
        'SKN-SET' => 'Aurora Care',
        'YGA-MAT' => 'FlowFit',
        'BAG-20L' => 'Trailhead',
    ];

    private const MARKETPLACE_ACCOUNT_COUNTS = [
        'ozon' => 2,
        'wildberries' => 2,
        'yandex_market' => 1,
    ];

    private const MARKETPLACE_ACCOUNT_WEIGHTS = [
        'ozon' => [0.58, 0.42],
        'wildberries' => [0.55, 0.45],
        'yandex_market' => [1.0],
    ];

    private const COMMISSION_RATES = [
        'wildberries' => 0.19,
        'ozon' => 0.15,
        'yandex_market' => 0.14,
    ];

    private const LOGISTICS_COSTS = [
        'wildberries' => 95.0,
        'ozon' => 80.0,
        'yandex_market' => 75.0,
    ];

    /** @var array<int, Collection<int, Order>> */
    private array $orders = [];

    /** @var array<int, array<string, mixed>> */
    private array $catalogs = [];

    /** @var array<int, array<int, array<string, mixed>>> */
    private array $accounts = [];

    /** @var array<int, array<string, array<string, mixed>>> */
    private array $warehouses = [];

    /** @var array<int, int> */
    private array $goalTargets = [];

    /** @var array<int, array<string, float>> */
    private array $costs = [];

    /** @var array<int, array<string, list<array{effective_from: string, cost: float}>>> */
    private array $costHistories = [];

    /**
     * @return Collection<int, Order>
     */
    public function orders(Seller $seller): Collection
    {
        return $this->orders[$seller->id] ??= $seller->orderQuery()
            ->with('items')
            ->orderBy('ordered_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Marketplace keys in the same order as the header filter.
     *
     * @return list<string>
     */
    public function marketplaceKeys(?Seller $seller = null): array
    {
        $keys = collect(['ozon', 'wildberries', 'yandex_market'])
            ->merge(array_keys(config('marketplaces', [])))
            ->unique()
            ->filter(fn (string $key): bool => (bool) config('marketplaces.'.$key))
            ->values()
            ->all();

        if ($seller !== null && $seller->marketplace && in_array($seller->marketplace, $keys, true)) {
            return [$seller->marketplace];
        }

        return $keys;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function accounts(Seller $seller): array
    {
        if (isset($this->accounts[$seller->id])) {
            return $this->accounts[$seller->id];
        }

        if ($seller->data_source === 'ozon') {
            $marketplaceConfig = config('marketplaces.ozon');
            $label = __($marketplaceConfig['short_label'] ?? $marketplaceConfig['label']);

            return $this->accounts[$seller->id] = [[
                'id' => 'ozon-'.$seller->id,
                'marketplace' => 'ozon',
                'name' => $seller->store_name.' · '.$label,
                'weight' => 1.0,
            ]];
        }

        if (! $seller->usesDemoData()) {
            return $this->accounts[$seller->id] = [];
        }

        $accounts = [];

        foreach ($this->marketplaceKeys($seller) as $marketplace) {
            $marketplaceConfig = config('marketplaces.'.$marketplace);
            $label = __($marketplaceConfig['short_label'] ?? $marketplaceConfig['label']);
            $count = self::MARKETPLACE_ACCOUNT_COUNTS[$marketplace] ?? 1;
            $weights = self::MARKETPLACE_ACCOUNT_WEIGHTS[$marketplace] ?? [1.0];

            for ($index = 0; $index < $count; $index++) {
                $accounts[] = [
                    'id' => $marketplace.'-'.($index + 1),
                    'marketplace' => $marketplace,
                    'name' => $seller->store_name.' · '.$label.($count > 1 ? ' #'.($index + 1) : ''),
                    'weight' => $weights[$index] ?? 0.0,
                ];
            }
        }

        return $this->accounts[$seller->id] = $accounts;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function warehouses(Seller $seller): array
    {
        if (isset($this->warehouses[$seller->id])) {
            return $this->warehouses[$seller->id];
        }

        if ($seller->data_source === 'ozon') {
            return $this->warehouses[$seller->id] = ProductStockSnapshot::query()
                ->where('seller_id', $seller->id)
                ->where('marketplace', 'ozon')
                ->current()
                ->select('warehouse_id', 'warehouse_name')
                ->distinct()
                ->orderBy('warehouse_name')
                ->get()
                ->mapWithKeys(fn (ProductStockSnapshot $row): array => [
                    (string) $row->warehouse_id => [
                        'id' => (string) $row->warehouse_id,
                        'marketplace' => 'ozon',
                        'name' => $row->warehouse_name ?: __('mypolka.cabinet.warehouses.ozon'),
                    ],
                ])
                ->all();
        }

        if (! $seller->usesDemoData()) {
            return $this->warehouses[$seller->id] = [];
        }

        $warehouses = [];

        foreach ($this->marketplaceKeys($seller) as $marketplace) {
            $warehouses[$marketplace] = [
                'id' => $marketplace,
                'marketplace' => $marketplace,
                'name' => __('mypolka.cabinet.warehouses.'.$marketplace),
            ];
        }

        return $this->warehouses[$seller->id] = $warehouses;
    }

    /**
     * @return array{key: string, label: string, short_label: string, dot_class: string, color: string}
     */
    public function marketplace(string $key): array
    {
        $config = config('marketplaces.'.$key);

        return [
            'key' => $key,
            'label' => __($config['label']),
            'short_label' => __($config['short_label'] ?? $config['label']),
            'dot_class' => $config['dot_class'],
            'color' => $config['color'],
        ];
    }

    /**
     * The seller's marketplace listings.
     *
     * @return array<string, array<string, mixed>>
     */
    public function catalog(Seller $seller): array
    {
        if (isset($this->catalogs[$seller->id])) {
            return $this->catalogs[$seller->id];
        }

        if ($seller->data_source === 'ozon') {
            return $this->catalogs[$seller->id] = $this->ozonCatalog($seller);
        }

        if (! $seller->usesDemoData()) {
            return $this->catalogs[$seller->id] = [];
        }

        $recentStart = now()->subDays(29)->startOfDay();
        $latest = [];
        $recentUnits = [];

        foreach ($this->orders($seller) as $order) {
            $billable = in_array($order->status, Order::BILLABLE_STATUSES, true);
            $recent = $billable && $order->ordered_at->gte($recentStart);

            foreach ($order->items as $item) {
                if (! $item->sku) {
                    continue;
                }

                $sku = (string) $item->sku;
                $listingId = $order->marketplace.':'.$sku;

                $latest[$sku] = [
                    'name' => (string) $item->product_name,
                    'price' => (float) $item->price,
                ];

                if ($recent) {
                    $recentUnits[$listingId] = ($recentUnits[$listingId] ?? 0) + (int) $item->quantity;
                }
            }
        }

        $accounts = $this->accounts($seller);
        $warehouses = $this->warehouses($seller);
        $costOverrides = $this->costMap($seller);
        $listings = [];

        foreach ($latest as $sku => $product) {
            $price = $product['price'];
            $costSeed = crc32('cost|'.$seller->id.'|'.$sku);
            $cost = $costOverrides[$sku] ?? round($price * (0.42 + (($costSeed % 19) / 100)), 2);
            $category = self::CATEGORY_BY_SKU[$sku] ?? 'other';
            $photoSeed = crc32('photo|'.$seller->id.'|'.$sku);

            foreach ($this->marketplaceKeys($seller) as $marketplace) {
                $listingId = $marketplace.':'.$sku;
                $contentSeed = crc32('content|'.$seller->id.'|'.$listingId);
                $hasPhoto = $photoSeed % 5 !== 0;
                $marketplaceConfig = config('marketplaces.'.$marketplace);
                $marketplaceAccounts = array_values(array_filter(
                    $accounts,
                    fn (array $account): bool => $account['marketplace'] === $marketplace,
                ));
                $account = $marketplaceAccounts[
                    crc32('account|'.$seller->id.'|'.$listingId) % max(1, count($marketplaceAccounts))
                ] ?? null;

                $stockSeed = crc32('stock|'.$seller->id.'|'.$listingId);
                $stockRoll = $stockSeed % 100;
                $targetDays = match (true) {
                    $stockRoll < 6 => 0.0,
                    $stockRoll < 21 => 1.0 + ($stockSeed % 5),
                    $stockRoll < 46 => 10.0 + (($stockSeed >> 3) % 21),
                    default => 30.0 + (($stockSeed >> 5) % 61),
                };
                $avgDaily = ($recentUnits[$listingId] ?? 0) / 30;
                $available = $targetDays > 0 && $avgDaily > 0
                    ? max(1, (int) round($avgDaily * $targetDays))
                    : 0;
                $inTransit = $stockSeed % 4 === 0 ? 5 + (($stockSeed >> 2) % 40) : 0;

                $listings[$listingId] = [
                    'id' => $listingId,
                    'sku' => $sku,
                    'name' => $product['name'],
                    'initials' => $this->initials($product['name']),
                    'category_key' => $category,
                    'category' => __('mypolka.categories.'.$category),
                    'marketplace' => $marketplace,
                    'marketplace_label' => __($marketplaceConfig['label']),
                    'short_label' => __($marketplaceConfig['short_label'] ?? $marketplaceConfig['label']),
                    'dot_class' => $marketplaceConfig['dot_class'],
                    'color' => $marketplaceConfig['color'],
                    'account_id' => $account['id'] ?? null,
                    'account_name' => $account['name'] ?? null,
                    'warehouse_id' => $warehouses[$marketplace]['id'] ?? $marketplace,
                    'warehouse_name' => $warehouses[$marketplace]['name'] ?? '',
                    'price' => $price,
                    'cost' => $cost,
                    'margin' => $price > 0 ? round(($price - $cost) / $price * 100, 1) : 0.0,
                    'available' => $available,
                    'in_transit' => $inTransit,
                    'has_photo' => $hasPhoto,
                    'brand' => self::BRAND_BY_SKU[$sku] ?? null,
                    'photo_count' => $hasPhoto ? 1 + ($contentSeed % 6) : 0,
                    'video_count' => $contentSeed % 3 === 0 ? 0 : 1 + ($contentSeed % 2),
                    'description_length' => $contentSeed % 6 === 0 ? 0 : 60 + ($contentSeed % 320),
                    'characteristics_count' => $contentSeed % 5 === 0 ? 0 : 2 + ($contentSeed % 9),
                    'has_seo_title' => $contentSeed % 7 !== 0,
                    'has_seo_description' => $contentSeed % 5 !== 0,
                    'has_barcode' => $contentSeed % 4 !== 0,
                    'marketplace_score' => $contentSeed % 6 === 0 ? 0 : 50 + ($contentSeed % 46),
                    'status' => $available > 0 ? 'active' : 'out_of_stock',
                ];
            }
        }

        uasort($listings, fn (array $a, array $b): int => [$a['name'], $a['marketplace']] <=> [$b['name'], $b['marketplace']]);

        return $this->catalogs[$seller->id] = $listings;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function ozonCatalog(Seller $seller): array
    {
        $products = Product::query()
            ->where('seller_id', $seller->id)
            ->where('marketplace', 'ozon')
            ->where('is_present', true)
            ->where('archived', false)
            ->orderBy('name')
            ->get();

        if ($products->isEmpty()) {
            return [];
        }

        $marketplace = 'ozon';
        $marketplaceConfig = config('marketplaces.'.$marketplace);
        $costOverrides = $this->costMap($seller);
        $listings = [];

        foreach ($products as $product) {
            $sku = (string) ($product->sku ?: $product->offer_id ?: $product->external_product_id);

            if ($sku === '') {
                continue;
            }

            $listingId = $marketplace.':'.$sku;
            $price = $product->price !== null ? (float) $product->price : null;
            $cost = $costOverrides[$sku] ?? ($product->cost !== null ? (float) $product->cost : null);
            $margin = $price !== null && $price > 0 && $cost !== null
                ? round(($price - $cost) / $price * 100, 1)
                : null;
            $category = $product->type_name ?: ($product->category_name ?: '—');
            $categoryKey = $product->category_id ? 'ozon-'.$product->category_id : 'ozon-other';

            $listings[$listingId] = [
                'id' => $listingId,
                'sku' => $sku,
                'name' => $product->name,
                'initials' => $this->initials((string) $product->name),
                'category_key' => $categoryKey,
                'category' => $category,
                'marketplace' => $marketplace,
                'marketplace_label' => __($marketplaceConfig['label']),
                'short_label' => __($marketplaceConfig['short_label'] ?? $marketplaceConfig['label']),
                'dot_class' => $marketplaceConfig['dot_class'],
                'color' => $marketplaceConfig['color'],
                'account_id' => $seller->id,
                'account_name' => $seller->store_name,
                'warehouse_id' => null,
                'warehouse_name' => '',
                'price' => $price,
                'cost' => $cost,
                'margin' => $margin,
                'available' => (int) $product->stock_available,
                'in_transit' => (int) $product->in_transit,
                'has_photo' => (bool) $product->has_photo,
                'brand' => $product->brand,
                'photo_count' => (int) $product->photo_count,
                'video_count' => (int) $product->video_count,
                'has_video' => (bool) $product->has_video,
                'description_length' => (int) $product->description_length,
                'characteristics_count' => (int) $product->characteristics_count,
                'has_seo_title' => (bool) $product->has_seo_title,
                'has_seo_description' => (bool) $product->has_seo_description,
                'has_barcode' => (bool) $product->has_barcode,
                'marketplace_score' => $product->content_rating !== null
                    ? (int) round((float) $product->content_rating)
                    : 0,
                'content_rating' => $product->content_rating !== null
                    ? (float) $product->content_rating
                    : null,
                'status' => $product->status === 'active' ? 'active' : 'out_of_stock',
            ];
        }

        uasort($listings, fn (array $a, array $b): int => $a['name'] <=> $b['name']);

        return $listings;
    }

    /**
     * @return array<string, float>
     */
    private function costMap(Seller $seller): array
    {
        if (isset($this->costs[$seller->id])) {
            return $this->costs[$seller->id];
        }

        $today = CarbonImmutable::today()->toDateString();
        $current = [];

        foreach ($this->costHistory($seller) as $sku => $versions) {
            $cost = null;

            foreach ($versions as $version) {
                if ($version['effective_from'] > $today) {
                    break;
                }

                $cost = $version['cost'];
            }

            if ($cost !== null) {
                $current[$sku] = $cost;
            }
        }

        return $this->costs[$seller->id] = $current;
    }

    /**
     * Cost that was in effect for a store/SKU on a given date. If there is no
     * manual history for that SKU, the fallback catalog cost is used. A history
     * that starts later than the requested date intentionally returns null for
     * real stores; demo catalogs keep their generated fallback cost.
     */
    public function costAt(Seller $seller, string $sku, CarbonInterface $date, ?float $fallback = null): ?float
    {
        $versions = $this->costHistory($seller)[$sku] ?? [];

        if ($versions === []) {
            return $fallback;
        }

        $day = CarbonImmutable::parse($date)->toDateString();
        $cost = null;

        foreach ($versions as $version) {
            if ($version['effective_from'] > $day) {
                break;
            }

            $cost = $version['cost'];
        }

        if ($cost === null && $seller->usesDemoData()) {
            return $fallback;
        }

        return $cost;
    }

    /**
     * @return array<string, list<array{effective_from: string, cost: float}>>
     */
    private function costHistory(Seller $seller): array
    {
        return $this->costHistories[$seller->id] ??= ProductCost::query()
            ->where('seller_id', $seller->id)
            ->whereNotNull('effective_from')
            ->orderBy('effective_from')
            ->orderBy('id')
            ->get()
            ->groupBy('sku')
            ->map(fn (Collection $versions): array => $versions
                ->map(fn (ProductCost $version): array => [
                    'effective_from' => $version->effective_from->toDateString(),
                    'cost' => (float) $version->cost,
                ])
                ->values()
                ->all())
            ->all();
    }

    public function goalTarget(Seller $seller): int
    {
        if (isset($this->goalTargets[$seller->id])) {
            return $this->goalTargets[$seller->id];
        }

        if ($seller->isAggregate()) {
            $total = 0;

            foreach (Seller::query()->whereIn('id', $seller->aggregateStoreIds())->orderBy('id')->get() as $store) {
                $total += $this->goalTarget($store);
            }

            return $this->goalTargets[$seller->id] = $total;
        }

        if ($seller->monthly_goal !== null) {
            return $this->goalTargets[$seller->id] = (int) $seller->monthly_goal;
        }

        $from = now()->subDays(89)->startOfDay();
        $revenue = $this->orders($seller)
            ->filter(fn (Order $order): bool => $order->ordered_at->gte($from)
                && $order->ordered_at->lte(now())
                && in_array($order->status, Order::BILLABLE_STATUSES, true))
            ->sum(fn (Order $order): float => (float) $order->total);

        $target = $revenue > 0
            ? max(10_000, (int) (ceil(($revenue / 3 * 1.2) / 1000) * 1000))
            : 0;

        return $this->goalTargets[$seller->id] = $target;
    }

    public function commissionRate(string $marketplace): float
    {
        return self::COMMISSION_RATES[$marketplace] ?? 0.15;
    }

    public function logisticsCost(string $marketplace): float
    {
        return self::LOGISTICS_COSTS[$marketplace] ?? 80.0;
    }

    private function initials(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];

        return mb_strtoupper(mb_substr($parts[0] ?? '', 0, 1).mb_substr($parts[1] ?? '', 0, 1));
    }
}
