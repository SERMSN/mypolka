<?php

namespace App\Services\Cabinet;

use App\Models\Seller;
use App\Support\Cabinet\CardCheck;
use App\Support\Cabinet\CardQualityStatus;
use App\Support\Format;
use App\Support\Ui\BadgeVariants;

/**
 * Product-card quality checklist for demo fixtures and real catalog rows.
 */
class CabinetProductCardService
{
    public function __construct(
        private readonly CabinetDataService $data,
        private readonly CabinetReadCache $cache,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function insights(Seller $seller, ?string $marketplace = null): array
    {
        return $this->cache->rememberCurrentRows(
            'product_card_insights',
            $seller,
            $marketplace,
            function () use ($seller, $marketplace): array {
                $realStore = $this->data->realMarketplaces($seller) !== [];
                $quality = [];
                $noPhoto = 0;
                $noBrand = 0;

                foreach ($this->listings($seller, $marketplace) as $listing) {
                    $item = $this->quality($listing, $realStore);
                    $quality[] = $item;
                    $noPhoto += $listing['photo_count'] > 0 ? 0 : 1;
                    $noBrand += filled($listing['brand']) ? 0 : 1;
                }

                $ratings = array_column($quality, 'rating');
                $averageRating = $ratings === [] ? 0 : (int) round(array_sum($ratings) / count($ratings));
                $badCards = count(array_filter(
                    $quality,
                    static fn (array $item): bool => $item['status'] === CardQualityStatus::Bad->value,
                ));
                $total = count($quality);

                $cards = [
                    [
                        'key' => 'cards',
                        'icon' => 'product-cards',
                        'label' => __('mypolka.cabinet.product_cards.cards.cards'),
                        'value' => Format::number($total),
                        'hint' => __('mypolka.cabinet.product_cards.cards.cards_hint'),
                        'tone' => null,
                    ],
                    [
                        'key' => 'rating',
                        'icon' => 'star',
                        'label' => __('mypolka.cabinet.product_cards.cards.rating'),
                        'value' => Format::percent($averageRating, 0),
                        'hint' => __('mypolka.cabinet.product_cards.cards.rating_hint'),
                        'tone' => $averageRating >= 80 ? 'green' : ($averageRating >= 55 ? 'amber' : 'red'),
                    ],
                    [
                        'key' => 'attention',
                        'icon' => 'alert-triangle',
                        'label' => __('mypolka.cabinet.product_cards.cards.attention'),
                        'value' => Format::number($badCards),
                        'hint' => __('mypolka.cabinet.product_cards.cards.attention_hint'),
                        'tone' => $badCards > 0 ? 'red' : 'green',
                    ],
                    [
                        'key' => 'media',
                        'icon' => 'camera',
                        'label' => __('mypolka.cabinet.product_cards.cards.media'),
                        'value' => Format::number($noPhoto).' / '.Format::number($noBrand),
                        'hint' => __('mypolka.cabinet.product_cards.cards.media_hint'),
                        'tone' => $noPhoto + $noBrand > 0 ? 'amber' : 'green',
                    ],
                ];

                $segments = [];
                $labels = [];
                $series = [];
                $colors = [];

                foreach (CardQualityStatus::cases() as $status) {
                    $count = count(array_filter(
                        $quality,
                        static fn (array $item): bool => $item['status'] === $status->value,
                    ));

                    if ($count === 0) {
                        continue;
                    }

                    $labels[] = $status->label();
                    $series[] = $count;
                    $colors[] = $status->color();
                    $segments[] = [
                        'key' => $status->value,
                        'label' => $status->label(),
                        'value' => Format::number($count),
                        'raw' => $count,
                        'percent' => $total > 0 ? round($count / $total * 100, 1) : 0.0,
                        'percent_formatted' => Format::percent($total > 0 ? round($count / $total * 100, 1) : 0.0),
                        'color' => $status->color(),
                    ];
                }

                $issueCounts = [];

                foreach ($quality as $item) {
                    foreach ($item['missing_keys'] as $key) {
                        $issueCounts[$key] = ($issueCounts[$key] ?? 0) + 1;
                    }
                }

                arsort($issueCounts);
                $issuePalette = ['#F79009', '#F04438', '#465FFF', '#7A5AF8', '#12B76A'];
                $issueItems = [];
                $issueIndex = 0;

                foreach (array_slice($issueCounts, 0, 5, true) as $key => $issueCount) {
                    $percent = $total > 0 ? round($issueCount / $total * 100, 1) : 0.0;
                    $issueItems[] = [
                        'key' => $key,
                        'label' => CardCheck::from($key)->label(),
                        'value' => Format::number($issueCount).' '.__('mypolka.cabinet.product_cards.cards_unit'),
                        'raw' => $issueCount,
                        'percent' => $percent,
                        'percent_formatted' => Format::percent($percent),
                        'color' => $issuePalette[$issueIndex % count($issuePalette)],
                    ];
                    $issueIndex++;
                }

                return [
                    'cards' => $cards,
                    'donut' => [
                        'title' => __('mypolka.cabinet.product_cards.donut_title'),
                        'total' => Format::number($total).' '.__('mypolka.cabinet.product_cards.cards_unit'),
                        'labels' => $labels,
                        'series' => $series,
                        'colors' => $colors,
                        'segments' => $segments,
                    ],
                    'details' => [
                        'title' => __('mypolka.cabinet.product_cards.details.title'),
                        'subtitle' => __('mypolka.cabinet.product_cards.details.subtitle'),
                        'total' => '',
                        'items' => $issueItems,
                        'empty' => __('mypolka.cabinet.product_cards.details.empty'),
                    ],
                ];
            },
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function rows(Seller $seller, ?string $marketplace = null): array
    {
        return $this->cache->rememberCurrentRows(
            'product_card_rows',
            $seller,
            $marketplace,
            function () use ($seller, $marketplace): array {
                $realStore = $this->data->realMarketplaces($seller) !== [];
                $rows = [];

                foreach ($this->listings($seller, $marketplace) as $listing) {
                    $quality = $this->quality($listing, $realStore);
                    $status = CardQualityStatus::from($quality['status']);
                    $issues = count($quality['missing_keys']);

                    $rows[] = [
                        'id' => $listing['id'],
                        'name' => $listing['name'],
                        'sku' => $listing['sku'],
                        'initials' => $listing['initials'],
                        'has_photo' => $listing['has_photo'],
                        'category' => $listing['category'],
                        'marketplace' => [
                            'key' => $listing['marketplace'],
                            'label' => $listing['marketplace_label'],
                            'short_label' => $listing['short_label'],
                            'dot_class' => $listing['dot_class'],
                        ],
                        'store' => $listing['account_name'],
                        'store_id' => $listing['account_id'],
                        'completeness' => Format::percent($quality['percent'], 0),
                        'completeness_raw' => $quality['percent'],
                        'completeness_tone' => $quality['percent'] >= 80 ? 'success' : ($quality['percent'] >= 50 ? 'warning' : 'error'),
                        'rating' => Format::percent($quality['rating'], 0),
                        'rating_raw' => $quality['rating'],
                        'rating_badge_class' => BadgeVariants::classes('light', $status->badgeColor(), 'sm'),
                        'score' => $quality['score'],
                        'status' => [
                            'key' => $status->value,
                            'label' => $status->label(),
                            'badge_class' => BadgeVariants::classes('light', $status->badgeColor(), 'sm'),
                        ],
                        'issues' => Format::number($issues),
                        'issues_raw' => $issues,
                        'issues_badge_class' => BadgeVariants::classes('light', $issues > 0 ? 'warning' : 'success', 'sm'),
                        'missing_keys' => $quality['missing_keys'],
                    ];
                }

                return $rows;
            },
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function detail(Seller $seller, string $listingId, ?string $marketplace = null): ?array
    {
        $listing = $this->data->catalog($seller)[$listingId] ?? null;

        if ($listing === null || ($marketplace !== null && $listing['marketplace'] !== $marketplace)) {
            return null;
        }

        $realStore = $this->data->realMarketplaces($seller) !== [];
        $quality = $this->quality($listing, $realStore);
        $status = CardQualityStatus::from($quality['status']);

        return [
            'id' => $listingId,
            'name' => $listing['name'],
            'sku' => $listing['sku'],
            'initials' => $listing['initials'],
            'has_photo' => $listing['has_photo'],
            'category' => $listing['category'],
            'marketplace' => [
                'key' => $listing['marketplace'],
                'label' => $listing['marketplace_label'],
                'short_label' => $listing['short_label'],
                'dot_class' => $listing['dot_class'],
            ],
            'store' => $listing['account_name'],
            'store_id' => $listing['account_id'],
            'quality' => [
                'percent' => $quality['percent'],
                'percent_formatted' => Format::percent($quality['percent'], 0),
                'rating' => $quality['rating'],
                'rating_formatted' => Format::percent($quality['rating'], 0),
                'score' => $quality['score'],
                'status' => [
                    'key' => $status->value,
                    'label' => $status->label(),
                    'badge_class' => BadgeVariants::classes('light', $status->badgeColor(), 'sm'),
                ],
                'checks' => $quality['checks'],
                'hints' => $quality['hints'],
            ],
            'content' => [
                'brand' => $listing['brand'] ?: '—',
                'photo_count' => $listing['photo_count'],
                'video_count' => $listing['video_count'],
                'has_video' => (bool) ($listing['has_video'] ?? ((int) $listing['video_count'] > 0)),
                'description_length' => $listing['description_length'],
                'characteristics_count' => $listing['characteristics_count'],
                'has_seo_title' => $listing['has_seo_title'],
                'has_seo_description' => $listing['has_seo_description'],
                'supports_seo' => ! $realStore,
                'supports_content_rating' => $realStore,
                'content_rating' => $listing['content_rating'] ?? null,
                'content_rating_formatted' => ($listing['content_rating'] ?? null) !== null
                    && (float) $listing['content_rating'] > 0
                    ? Format::number((float) $listing['content_rating'], 1).' / 100'
                    : '—',
                'has_barcode' => $listing['has_barcode'],
                'marketplace_score' => $listing['marketplace_score'],
                'price' => Format::currency($listing['price']),
                'cost' => Format::currency($listing['cost'], 2),
                'stock' => Format::number($listing['available']).' '.__('mypolka.cabinet.units.pcs'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $listing
     * @return array{percent: int, rating: int, score: int, status: string, checks: list<array<string, mixed>>, missing_keys: list<string>, hints: list<string>}
     */
    public function quality(array $listing, bool $realStore = false): array
    {
        if ($realStore) {
            $checks = [
                $this->check(CardCheck::Title, mb_strlen((string) $listing['name']) >= 15),
                $this->check(CardCheck::Brand, filled($listing['brand'])),
                $this->check(CardCheck::Photo, (int) $listing['photo_count'] > 0),
                $this->check(CardCheck::Description, (int) $listing['description_length'] >= 150),
                $this->check(CardCheck::Characteristics, (int) $listing['characteristics_count'] >= 3),
                $this->check(CardCheck::Video, (bool) ($listing['has_video'] ?? false)),
                $this->check(CardCheck::Content, (float) ($listing['content_rating'] ?? 0) > 0),
                $this->check(CardCheck::Barcode, (bool) $listing['has_barcode']),
            ];
        } else {
            $checks = [
                $this->check(CardCheck::Title, mb_strlen((string) $listing['name']) >= 15),
                $this->check(CardCheck::Brand, filled($listing['brand'])),
                $this->check(CardCheck::Photo, (int) $listing['photo_count'] > 0),
                $this->check(CardCheck::Description, (int) $listing['description_length'] >= 150),
                $this->check(CardCheck::Characteristics, (int) $listing['characteristics_count'] >= 3),
                $this->check(CardCheck::Video, (int) $listing['video_count'] > 0),
                $this->check(CardCheck::Seo, (bool) $listing['has_seo_title'] && (bool) $listing['has_seo_description']),
                $this->check(CardCheck::Barcode, (bool) $listing['has_barcode']),
                $this->check(CardCheck::Cost, (float) $listing['cost'] > 0),
            ];
        }

        $missing = array_values(array_filter($checks, static fn (array $check): bool => ! $check['ok']));
        $filled = count($checks) - count($missing);
        $percent = (int) round($filled / max(1, count($checks)) * 100);
        $score = (int) ($listing['marketplace_score'] ?? 0);
        $rating = (int) round($percent * 0.65 + $score * 0.35);
        $status = CardQualityStatus::fromRating($rating);
        $hints = array_map(static fn (array $check): string => $check['hint'], $missing);

        if ($score > 0 && $score < 60) {
            $hints[] = __('mypolka.cabinet.product_cards.hints.marketplace_score', ['score' => $score]);
        }

        return [
            'percent' => $percent,
            'rating' => $rating,
            'score' => $score,
            'status' => $status->value,
            'checks' => $checks,
            'missing_keys' => array_map(static fn (array $check): string => $check['key'], $missing),
            'hints' => $hints,
        ];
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
     * @return array{key: string, label: string, ok: bool, hint: string}
     */
    private function check(CardCheck $check, bool $ok): array
    {
        return [
            'key' => $check->value,
            'label' => $check->label(),
            'ok' => $ok,
            'hint' => $check->hint(),
        ];
    }
}
