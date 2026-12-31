<?php

namespace App\Services\Cabinet;

use App\Models\ProductPriceSnapshot;
use App\Models\Seller;
use App\Support\Cabinet\CabinetPeriod;
use App\Support\Cabinet\Sparkline;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Per-seller price snapshots and deterministic price history.
 */
class CabinetPriceService
{
    /** @var array<int, array<string, array<string, mixed>>> */
    private array $points = [];

    /** @var array<string, array<string, list<array{date: CarbonImmutable, price: float}>>> */
    private array $snapshotSeries = [];

    public function __construct(
        private readonly CabinetDataService $data,
        private readonly CabinetReadCache $cache,
    ) {}

    /**
     * @return array{cards: list<array<string, mixed>>, donut: array<string, mixed>}
     */
    public function insights(Seller $seller, CabinetPeriod $period, ?string $marketplace = null): array
    {
        $listings = $this->listings($seller, $marketplace);
        $count = count($listings);
        $prices = array_map(static fn (array $listing): float => (float) $listing['price'], $listings);
        $average = $count > 0 ? array_sum($prices) / $count : 0.0;
        $min = $count > 0 ? min($prices) : 0.0;
        $max = $count > 0 ? max($prices) : 0.0;
        $channels = [];

        foreach ($listings as $listing) {
            $channels[$listing['marketplace']] = ($channels[$listing['marketplace']] ?? 0) + 1;
        }

        $labels = [];
        $series = [];
        $colors = [];
        $segments = [];

        foreach ($this->data->marketplaceKeys($seller) as $key) {
            $channelCount = $channels[$key] ?? 0;

            if ($channelCount <= 0) {
                continue;
            }

            $channel = $this->data->marketplace($key);
            $percent = $count > 0 ? round($channelCount / $count * 100, 1) : 0.0;
            $labels[] = $channel['label'];
            $series[] = $channelCount;
            $colors[] = $channel['color'];
            $segments[] = [
                'key' => $key,
                'label' => $channel['short_label'],
                'value' => Format::number($channelCount),
                'raw' => $channelCount,
                'percent' => $percent,
                'percent_formatted' => Format::percent($percent),
                'color' => $channel['color'],
            ];
        }

        $bands = [
            ['key' => 'under_1000', 'min' => null, 'max' => 1000, 'color' => '#465FFF'],
            ['key' => '1000_3000', 'min' => 1000, 'max' => 3000, 'color' => '#7592FF'],
            ['key' => '3000_5000', 'min' => 3000, 'max' => 5000, 'color' => '#F79009'],
            ['key' => 'over_5000', 'min' => 5000, 'max' => null, 'color' => '#7A5AF8'],
        ];
        $priceBandItems = [];

        foreach ($bands as $band) {
            $bandCount = count(array_filter($prices, static function (float $price) use ($band): bool {
                return ($band['min'] === null || $price >= $band['min'])
                    && ($band['max'] === null || $price < $band['max']);
            }));

            if ($band['min'] === null) {
                $label = __('mypolka.cabinet.prices.details.range_under', [
                    'max' => Format::number($band['max']),
                ]);
            } elseif ($band['max'] === null) {
                $label = __('mypolka.cabinet.prices.details.range_over', [
                    'min' => Format::number($band['min']),
                ]);
            } else {
                $label = __('mypolka.cabinet.prices.details.range_between', [
                    'min' => Format::number($band['min']),
                    'max' => Format::number($band['max']),
                ]);
            }

            $percent = $count > 0 ? round($bandCount / $count * 100, 1) : 0.0;
            $priceBandItems[] = [
                'key' => $band['key'],
                'label' => $label,
                'value' => Format::number($bandCount).' '.__('mypolka.cabinet.units.sku'),
                'raw' => $bandCount,
                'percent' => $percent,
                'percent_formatted' => Format::percent($percent),
                'color' => $band['color'],
            ];
        }

        return [
            'cards' => [
                [
                    'key' => 'average',
                    'icon' => 'tag',
                    'label' => __('mypolka.cabinet.prices.cards.average'),
                    'value' => Format::currency($average),
                    'hint' => __('mypolka.cabinet.prices.cards.average_hint', [
                        'count' => Format::number($count),
                    ]),
                    'tone' => null,
                ],
                [
                    'key' => 'min',
                    'icon' => 'arrow-down',
                    'label' => __('mypolka.cabinet.prices.cards.min'),
                    'value' => Format::currency($min),
                    'hint' => __('mypolka.cabinet.prices.cards.min_hint'),
                    'tone' => null,
                ],
                [
                    'key' => 'max',
                    'icon' => 'arrow-up',
                    'label' => __('mypolka.cabinet.prices.cards.max'),
                    'value' => Format::currency($max),
                    'hint' => __('mypolka.cabinet.prices.cards.max_hint'),
                    'tone' => null,
                ],
                [
                    'key' => 'channels',
                    'icon' => 'users',
                    'label' => __('mypolka.cabinet.prices.cards.channels'),
                    'value' => Format::number(count($channels)),
                    'hint' => __('mypolka.cabinet.prices.cards.channels_hint'),
                    'tone' => null,
                ],
            ],
            'donut' => [
                'title' => __('mypolka.cabinet.prices.donut_title'),
                'total' => Format::number($count).' '.__('mypolka.cabinet.units.sku'),
                'labels' => $labels,
                'series' => $series,
                'colors' => $colors,
                'segments' => $segments,
            ],
            'details' => [
                'title' => __('mypolka.cabinet.prices.details.title'),
                'subtitle' => __('mypolka.cabinet.prices.details.subtitle'),
                'total' => Format::number($count).' '.__('mypolka.cabinet.units.sku'),
                'items' => $priceBandItems,
                'empty' => __('mypolka.cabinet.prices.details.empty'),
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function rows(Seller $seller, CabinetPeriod $period, ?string $marketplace = null): array
    {
        return $this->cache->rememberPeriodRows(
            'price_rows',
            $seller,
            $period,
            $marketplace,
            function () use ($seller, $period, $marketplace): array {
                [$from, $to] = $period->range();

                return array_map(
                    fn (array $listing): array => $this->present($seller, $listing, $from, $to),
                    $this->listings($seller, $marketplace),
                );
            },
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function history(Seller $seller, string $listingId, CabinetPeriod $period): ?array
    {
        $listing = $this->data->catalog($seller)[$listingId] ?? null;

        if ($listing === null || (float) $listing['price'] <= 0) {
            return null;
        }

        [$from, $to] = $period->range();
        $points = $this->points($seller, $listing, $from, $to);
        $prices = array_column($points, 'price');
        $oldest = $points[0]['price'];
        $current = (float) $listing['price'];
        $change = $oldest > 0 ? round(($current - $oldest) / $oldest * 100, 1) : 0.0;
        $updated = $points[count($points) - 1]['date'];
        $history = array_map(
            fn (array $point): array => [
                'date' => Format::date($point['date']),
                'date_iso' => $point['date']->toDateString(),
                'price' => Format::currency($point['price']),
                'price_raw' => $point['price'],
            ],
            array_slice(array_reverse($points), 0, 10),
        );

        return [
            'id' => $listing['id'],
            'name' => $listing['name'],
            'sku' => $listing['sku'],
            'initials' => $listing['initials'],
            'store' => $listing['account_name'],
            'marketplace' => $this->data->marketplace($listing['marketplace']),
            'period_label' => $period->label(),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'price' => Format::currency($current),
            'price_raw' => $current,
            'change' => Format::percent($change, 1, true),
            'change_raw' => $change,
            'change_tone' => $this->changeTone($change),
            'min' => Format::currency(min($prices)),
            'min_raw' => min($prices),
            'max' => Format::currency(max($prices)),
            'max_raw' => max($prices),
            'updated' => Format::date($updated),
            'updated_raw' => $updated->toDateString(),
            'chart' => Sparkline::paths($prices),
            'history' => $history,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listings(Seller $seller, ?string $marketplace): array
    {
        return array_values(array_filter(
            $this->data->catalog($seller),
            fn (array $listing): bool => (float) $listing['price'] > 0
                && ($marketplace === null || $listing['marketplace'] === $marketplace),
        ));
    }

    /**
     * @param  array<string, mixed>  $listing
     * @return array<string, mixed>
     */
    private function present(Seller $seller, array $listing, CarbonInterface $from, CarbonInterface $to): array
    {
        $points = $this->points($seller, $listing, $from, $to);
        $prices = array_column($points, 'price');
        $oldest = $points[0]['price'];
        $current = (float) $listing['price'];
        $change = $oldest > 0 ? round(($current - $oldest) / $oldest * 100, 1) : 0.0;
        $updated = $points[count($points) - 1]['date'];

        return [
            'id' => $listing['id'],
            'name' => $listing['name'],
            'sku' => $listing['sku'],
            'initials' => $listing['initials'],
            'store' => $listing['account_name'],
            'marketplace' => $this->data->marketplace($listing['marketplace']),
            'price' => Format::currency($current),
            'price_raw' => $current,
            'cost' => Format::currency($listing['cost'], 2),
            'cost_raw' => $listing['cost'],
            'change' => Format::percent($change, 1, true),
            'change_raw' => $change,
            'change_tone' => $this->changeTone($change),
            'min' => Format::currency(min($prices)),
            'min_raw' => min($prices),
            'max' => Format::currency(max($prices)),
            'max_raw' => max($prices),
            'updated' => Format::date($updated),
            'updated_raw' => $updated->toDateString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $listing
     * @return list<array{date: CarbonImmutable, price: float}>
     */
    private function points(Seller $seller, array $listing, CarbonInterface $from, CarbonInterface $to): array
    {
        $cacheKey = sprintf(
            '%d|%s|%s|%s',
            $seller->id,
            $listing['id'],
            $from->toDateString(),
            $to->toDateString(),
        );

        if (isset($this->points[$seller->id][$cacheKey])) {
            return $this->points[$seller->id][$cacheKey];
        }

        if (! $seller->usesDemoData()) {
            $listingSellerId = (int) ($listing['seller_id'] ?? $seller->id);
            $snapshots = $this->snapshotSeries($seller, $from, $to)[
                $listingSellerId.'|'.$listing['marketplace'].'|'.$listing['sku']
            ] ?? [];

            if ($snapshots !== []) {
                return $this->points[$seller->id][$cacheKey] = $snapshots;
            }

            return $this->points[$seller->id][$cacheKey] = [[
                'date' => CarbonImmutable::now(),
                'price' => (float) $listing['price'],
            ]];
        }

        $today = CarbonImmutable::now()->startOfDay();
        $start = $from->startOfDay();
        $end = $to->startOfDay();
        $days = (int) round(($end->getTimestamp() - $start->getTimestamp()) / 86400) + 1;
        $step = max(1, (int) ceil($days / 28));
        $seed = (int) crc32('price|'.$seller->id.'|'.$listing['id']);
        $trend = (($seed % 21) - 10) / 30000;
        $phase = ($seed % 45) / 14;
        $phaseNow = sin($phase) * 0.035;
        $points = [];

        for ($offset = 0; $offset < $days; $offset += $step) {
            $date = $start->addDays($offset);
            $daysAgo = (int) round(($today->getTimestamp() - $date->getTimestamp()) / 86400);
            $wave = sin(($daysAgo / 14) + $phase) * 0.035 - $phaseNow;
            $price = round((float) $listing['price'] * (1 + ($trend * $daysAgo) + $wave), 2);
            $points[] = ['date' => $date, 'price' => max(0.01, $price)];
        }

        $lastDate = $points[count($points) - 1]['date'];

        if ($lastDate->lt($end)) {
            $daysAgo = (int) round(($today->getTimestamp() - $end->getTimestamp()) / 86400);
            $wave = sin(($daysAgo / 14) + $phase) * 0.035 - $phaseNow;
            $price = round((float) $listing['price'] * (1 + ($trend * $daysAgo) + $wave), 2);
            $points[] = ['date' => $end, 'price' => max(0.01, $price)];
        }

        return $this->points[$seller->id][$cacheKey] = $points;
    }

    /**
     * Load the price snapshots for the whole period once instead of querying
     * them per catalog listing.
     *
     * @return array<string, list<array{date: CarbonImmutable, price: float}>>
     */
    private function snapshotSeries(
        Seller $seller,
        CarbonInterface $from,
        CarbonInterface $to,
    ): array {
        $key = $seller->id.'|'.$from->toDateString().'|'.$to->toDateString();

        if (isset($this->snapshotSeries[$key])) {
            return $this->snapshotSeries[$key];
        }

        return $this->snapshotSeries[$key] = ProductPriceSnapshot::query()
            ->whereIn('seller_id', $seller->dataStoreIds())
            ->whereBetween('snapshot_date', [
                CarbonImmutable::parse($from)->startOfDay(),
                CarbonImmutable::parse($to)->endOfDay(),
            ])
            ->orderBy('snapshot_date')
            ->get()
            ->groupBy(fn (ProductPriceSnapshot $snapshot): string => $snapshot->seller_id.'|'.$snapshot->marketplace.'|'.$snapshot->sku)
            ->map(fn ($rows): array => $rows
                ->map(fn (ProductPriceSnapshot $snapshot): array => [
                    'date' => CarbonImmutable::parse($snapshot->snapshot_date->toDateString()),
                    'price' => (float) $snapshot->price,
                ])
                ->values()
                ->all())
            ->all();
    }

    private function changeTone(float $change): string
    {
        return $change < 0 ? 'green' : ($change > 0 ? 'red' : 'gray');
    }
}
