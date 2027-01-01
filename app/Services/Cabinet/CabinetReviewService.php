<?php

namespace App\Services\Cabinet;

use App\Models\MarketplaceReview;
use App\Models\MarketplaceReviewComment;
use App\Models\Seller;
use App\Services\Ozon\OzonApiException;
use App\Services\Ozon\OzonClient;
use App\Services\Subscriptions\ProductAccessService;
use App\Services\Wb\WbApiException;
use App\Services\Wb\WbClient;
use App\Support\Cabinet\CabinetPeriod;
use App\Support\Format;
use App\Support\Ui\BadgeVariants;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Per-seller reviews: demo fixtures, session-scoped demo replies and synced
 * marketplace reviews.
 */
class CabinetReviewService
{
    /** @var array<int, list<array<string, mixed>>> */
    private array $baseReviews = [];

    /** @var array<int, array<string, string>> */
    private const RATING_COLORS = [
        5 => '#12B886',
        4 => '#465FFF',
        3 => '#F79009',
        2 => '#F97316',
        1 => '#F04438',
    ];

    public function __construct(
        private readonly CabinetDataService $data,
        private readonly CabinetDemoState $state,
        private readonly ProductAccessService $products,
        private readonly CabinetReadCache $cache,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function insights(Seller $seller, CabinetPeriod $period, ?string $marketplace = null): array
    {
        $rows = $this->rows($seller, $period, $marketplace);
        $total = count($rows);
        $unanswered = count(array_filter($rows, fn (array $row): bool => ! $row['answered']));
        $negative = count(array_filter(
            $rows,
            fn (array $row): bool => in_array($row['rating_raw'], [1, 2], true),
        ));
        $average = $total > 0
            ? round(array_sum(array_column($rows, 'rating_raw')) / $total, 1)
            : 0.0;
        $distribution = [];

        foreach ([5, 4, 3, 2, 1] as $rating) {
            $count = count(array_filter(
                $rows,
                fn (array $row): bool => $row['rating_raw'] === $rating,
            ));
            $percent = $total > 0 ? round($count / $total * 100, 1) : 0.0;
            $distribution[] = [
                'rating' => $rating,
                'count' => $count,
                'count_formatted' => Format::number($count),
                'percent' => $percent,
                'percent_formatted' => Format::percent($percent),
                'color' => self::RATING_COLORS[$rating],
            ];
        }

        $unavailable = $this->data->realMarketplaces($seller) !== []
            && (bool) $seller->reviews_unavailable;
        $unavailableReason = $unavailable ? $seller->reviews_unavailable_reason : null;

        return [
            'cards' => [
                [
                    'key' => 'total',
                    'icon' => 'message-circle',
                    'label' => __('mypolka.cabinet.reviews.cards.total'),
                    'value' => Format::number($total),
                    'hint' => __('mypolka.cabinet.reviews.cards.total_hint'),
                    'tone' => null,
                ],
                [
                    'key' => 'unanswered',
                    'icon' => 'chat',
                    'label' => __('mypolka.cabinet.reviews.cards.unanswered'),
                    'value' => Format::number($unanswered),
                    'hint' => __('mypolka.cabinet.reviews.cards.unanswered_hint'),
                    'tone' => $unanswered > 0 ? 'amber' : 'green',
                ],
                [
                    'key' => 'average',
                    'icon' => 'star',
                    'label' => __('mypolka.cabinet.reviews.cards.average'),
                    'value' => Format::number($average, 1),
                    'hint' => __('mypolka.cabinet.reviews.cards.average_hint'),
                    'tone' => null,
                ],
                [
                    'key' => 'negative',
                    'icon' => 'alert-triangle',
                    'label' => __('mypolka.cabinet.reviews.cards.negative'),
                    'value' => Format::number($negative),
                    'hint' => __('mypolka.cabinet.reviews.cards.negative_hint'),
                    'tone' => $negative > 0 ? 'red' : 'green',
                ],
            ],
            'distribution' => $distribution,
            'total' => $total,
            'unavailable' => $unavailable,
            'unavailable_reason' => $unavailableReason,
            'unavailable_message' => $unavailable ? match ($unavailableReason) {
                'subscription' => __('mypolka.cabinet.reviews.availability.reasons.subscription'),
                'permission' => __('mypolka.cabinet.reviews.availability.reasons.permission'),
                'credentials' => __('mypolka.cabinet.reviews.availability.reasons.credentials'),
                default => __('mypolka.cabinet.reviews.availability.unavailable'),
            } : null,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function rows(Seller $seller, CabinetPeriod $period, ?string $marketplace = null): array
    {
        $isReal = $this->data->realMarketplaces($seller) !== [];

        return $this->cache->rememberPeriodRows(
            'reviews',
            $seller,
            $period,
            $marketplace,
            function () use ($seller, $period, $marketplace, $isReal): array {
                [$from, $to] = $period->range();
                $replies = $isReal ? [] : $this->state->reviewReplies($seller);

                return array_values(array_map(
                    fn (array $review): array => $this->present($review, $replies[$review['id']] ?? null),
                    array_filter(
                        $this->baseReviews($seller),
                        fn (array $review): bool => $review['published_at']->betweenIncluded($from, $to)
                            && ($marketplace === null || $review['marketplace'] === $marketplace),
                    ),
                ));
            },
            ! $isReal,
        );
    }

    public function unansweredCountInPeriod(
        Seller $seller,
        CabinetPeriod $period,
        ?string $marketplace = null,
    ): int {
        [$from, $to] = $period->range();
        $replies = $this->data->realMarketplaces($seller) !== []
            ? []
            : $this->state->reviewReplies($seller);

        return count(array_filter(
            $this->baseReviews($seller),
            function (array $review) use ($from, $to, $marketplace, $replies): bool {
                if (! $review['published_at']->betweenIncluded($from, $to)) {
                    return false;
                }

                if ($marketplace !== null && $review['marketplace'] !== $marketplace) {
                    return false;
                }

                return ! $review['answered'] && ! isset($replies[$review['id']]);
            },
        ));
    }

    public function reply(Seller $seller, string $reviewId, string $answer): bool
    {
        $marketplaces = $this->data->realMarketplaces($seller);

        if ($marketplaces !== []) {
            $review = MarketplaceReview::query()
                ->whereIn('seller_id', $this->data->realStoreIds($seller))
                ->whereIn('marketplace', $marketplaces)
                ->where('external_review_id', $reviewId)
                ->first();

            if ($review === null) {
                return false;
            }

            $store = $seller->isAggregate()
                ? Seller::query()->find($review->seller_id)
                : $seller;

            if ($store === null) {
                return false;
            }

            return $this->replyReal($store, $review, $answer);
        }

        $exists = collect($this->baseReviews($seller))->contains('id', $reviewId);

        if (! $exists) {
            return false;
        }

        $this->state->saveReviewReply($seller, $reviewId, trim($answer));
        $this->cache->invalidateSeller($seller);

        return true;
    }

    public function unansweredCount(Seller $seller): int
    {
        $replies = $this->data->realMarketplaces($seller) !== []
            ? []
            : $this->state->reviewReplies($seller);

        return count(array_filter(
            $this->baseReviews($seller),
            fn (array $review): bool => ! $review['answered'] && ! isset($replies[$review['id']]),
        ));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function baseReviews(Seller $seller): array
    {
        if (isset($this->baseReviews[$seller->id])) {
            return $this->baseReviews[$seller->id];
        }

        if ($this->data->realMarketplaces($seller) !== []) {
            $reviews = $this->realReviews($seller);
            $access = $this->products->forSeller($seller);

            if ($access->hasLocked()) {
                $reviews = array_values(array_filter(
                    $reviews,
                    fn (array $review): bool => $access->allows((string) $review['listing_id']),
                ));
            }

            return $this->baseReviews[$seller->id] = $reviews;
        }

        if (! $seller->usesDemoData()) {
            return $this->baseReviews[$seller->id] = [];
        }

        $now = CarbonImmutable::now();
        $reviews = [];

        foreach ($this->data->catalog($seller) as $listing) {
            foreach ([0, 1] as $index) {
                $id = $listing['id'].':'.$index;
                $seed = (int) crc32('review|'.$seller->id.'|'.$id);
                $daysAgo = $index === 0 ? $seed % 7 : 7 + ($seed % 173);
                $published = $now->subDays($daysAgo)->setTime(10 + ($seed % 8), $seed % 60);

                if ($published->gt($now)) {
                    $published = $now->subHours(1)->subMinutes($seed % 120);
                }

                $roll = (int) crc32('review-rating|'.$seller->id.'|'.$id) % 100;
                $rating = $roll < 45 ? 5 : ($roll < 75 ? 4 : ($roll < 90 ? 3 : ($roll < 96 ? 2 : 1)));
                $answeredRoll = (int) crc32('review-answer|'.$seller->id.'|'.$id) % 100;
                $answered = $index === 0 ? $answeredRoll < 30 : $answeredRoll < 80;
                $samples = __('mypolka.cabinet.reviews.samples.'.$rating);
                $answerSamples = __('mypolka.cabinet.reviews.answers');
                $text = $this->choice($samples, $seed);
                $answer = $answered ? $this->choice($answerSamples, (int) crc32('answer|'.$seller->id.'|'.$id)) : null;
                $answeredAt = $answered
                    ? $published->addHours(1 + ($seed % 8))->addMinutes($seed % 60)
                    : null;

                if ($answeredAt !== null && $answeredAt->gt($now)) {
                    $answeredAt = $now->subMinutes(1);
                }

                $reviews[] = [
                    'id' => $id,
                    'listing_id' => $listing['id'],
                    'name' => $listing['name'],
                    'sku' => $listing['sku'],
                    'initials' => $listing['initials'],
                    'store' => $listing['account_name'],
                    'marketplace' => $listing['marketplace'],
                    'rating' => $rating,
                    'text' => $text,
                    'author' => __('mypolka.cabinet.reviews.customer', ['number' => 1000 + ($seed % 9000)]),
                    'published_at' => $published,
                    'answered' => $answered,
                    'answer' => $answer,
                    'answered_at' => $answeredAt,
                    'seed' => $seed,
                ];
            }
        }

        return $this->baseReviews[$seller->id] = $reviews;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function realReviews(Seller $seller): array
    {
        $marketplaces = $this->data->realMarketplaces($seller);
        $storeIds = $this->data->realStoreIds($seller);
        $stores = Seller::query()
            ->whereIn('id', $storeIds)
            ->get()
            ->keyBy('id');

        return MarketplaceReview::query()
            ->whereIn('seller_id', $storeIds)
            ->whereIn('marketplace', $marketplaces)
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get()
            ->map(function (MarketplaceReview $review) use ($stores, $seller): array {
                $marketplace = (string) $review->marketplace;
                $config = config('marketplaces.'.$marketplace);
                $label = __($config['short_label'] ?? $config['label']);
                $sku = (string) ($review->sku ?? '');
                $name = $review->product_name
                    ?: __('mypolka.cabinet.reviews.unknownProduct', ['sku' => $sku !== '' ? $sku : '—']);
                $store = $stores->get($review->seller_id);
                $storeName = $store !== null
                    ? $store->store_name.' · '.$label
                    : $seller->store_name.' · '.$label;
                $author = __('mypolka.cabinet.reviews.customer', [
                    'number' => 1000 + (abs((int) crc32('review|'.$review->external_review_id)) % 9000),
                ]);

                if ($marketplace === 'ozon') {
                    $author = __('mypolka.cabinet.reviews.ozonCustomer');
                } elseif (is_string($review->raw_payload['userName'] ?? null)
                    && trim($review->raw_payload['userName']) !== '') {
                    $author = trim($review->raw_payload['userName']);
                }

                return [
                    'id' => $review->external_review_id,
                    'listing_id' => $marketplace.':'.$sku,
                    'name' => $name,
                    'sku' => $sku,
                    'initials' => $this->initials($name),
                    'store' => $storeName,
                    'marketplace' => $marketplace,
                    'rating' => (int) $review->rating,
                    'text' => (string) ($review->text ?? ''),
                    'author' => $author,
                    'published_at' => $review->published_at ?? CarbonImmutable::now(),
                    'answered' => (bool) $review->answered,
                    'answer' => $review->answer_text,
                    'answered_at' => $review->answer_published_at,
                    'photos_amount' => (int) $review->photos_amount,
                    'videos_amount' => (int) $review->videos_amount,
                ];
            })
            ->values()
            ->all();
    }

    private function replyReal(Seller $seller, MarketplaceReview $review, string $answer): bool
    {
        if ($review->marketplace === 'wildberries') {
            return $this->replyWb($seller, $review, $answer);
        }

        return $this->replyOzon($seller, $review, $answer);
    }

    private function replyOzon(Seller $seller, MarketplaceReview $review, string $answer): bool
    {
        $reviewId = (string) $review->external_review_id;
        $text = trim($answer);
        $client = new OzonClient($seller);

        try {
            $response = $client->createReviewComment($reviewId, $text);
        } catch (OzonApiException $exception) {
            if ($exception->status === 403) {
                $seller->forceFill(['reviews_unavailable' => true])->save();
                $this->cache->invalidateStore($seller->getKey());
            }

            throw $exception;
        }

        $commentId = (string) ($response['comment_id'] ?? '');
        if ($commentId === '') {
            $commentId = 'local-'.Str::uuid();
        }

        $now = CarbonImmutable::now();

        MarketplaceReviewComment::query()->updateOrCreate(
            [
                'seller_id' => $seller->id,
                'marketplace' => 'ozon',
                'external_comment_id' => $commentId,
            ],
            [
                'review_id' => $review->getKey(),
                'is_owner' => true,
                'is_published' => true,
                'is_official' => false,
                'is_rejected' => false,
                'text' => $text,
                'published_at' => $now,
                'raw_payload' => [
                    'id' => $commentId,
                    'is_owner' => true,
                    'is_published' => true,
                    'text' => $text,
                    'published_at' => $now->toIso8601String(),
                ],
                'synced_at' => $now,
            ],
        );

        $review->forceFill([
            'answered' => true,
            'answer_text' => $text,
            'answer_published_at' => $now,
            'status' => 'PROCESSED',
            'comments_amount' => $review->comments()->count(),
            'synced_at' => $now,
        ])->save();

        $this->cache->invalidateStore($seller->getKey());

        return true;
    }

    private function replyWb(Seller $seller, MarketplaceReview $review, string $answer): bool
    {
        $reviewId = (string) $review->external_review_id;
        $text = trim($answer);
        $client = new WbClient($seller);

        try {
            $client->feedbackAnswer($reviewId, $text);
        } catch (WbApiException $exception) {
            if ($exception->status === 403) {
                $seller->forceFill(['reviews_unavailable' => true])->save();
                $this->cache->invalidateStore($seller->getKey());
            }

            throw $exception;
        }

        $now = CarbonImmutable::now();
        $commentId = $reviewId.':answer';

        MarketplaceReviewComment::query()->updateOrCreate(
            [
                'seller_id' => $seller->id,
                'marketplace' => 'wildberries',
                'external_comment_id' => $commentId,
            ],
            [
                'review_id' => $review->getKey(),
                'is_owner' => true,
                'is_published' => true,
                'is_official' => false,
                'is_rejected' => false,
                'text' => $text,
                'published_at' => $now,
                'raw_payload' => [
                    'id' => $commentId,
                    'is_owner' => true,
                    'is_published' => true,
                    'text' => $text,
                    'published_at' => $now->toIso8601String(),
                ],
                'synced_at' => $now,
            ],
        );

        $review->forceFill([
            'answered' => true,
            'answer_text' => $text,
            'answer_published_at' => $now,
            'comments_amount' => $review->comments()->count(),
            'synced_at' => $now,
        ])->save();

        $this->cache->invalidateStore($seller->getKey());

        return true;
    }

    /**
     * @param  array<string, mixed>  $review
     * @param  array{answer: string, answered_at: string}|null  $reply
     * @return array<string, mixed>
     */
    private function present(array $review, ?array $reply): array
    {
        $answered = $review['answered'];
        $answer = $review['answer'];
        $answeredAt = $review['answered_at'];

        if ($reply !== null) {
            $answered = true;
            $answer = $reply['answer'];
            $answeredAt = CarbonImmutable::parse($reply['answered_at']);
        }

        $rating = (int) $review['rating'];
        $ratingColor = $rating >= 4 ? 'success' : ($rating === 3 ? 'warning' : 'error');
        $statusColor = $answered ? 'success' : 'warning';

        return [
            'id' => $review['id'],
            'name' => $review['name'],
            'sku' => $review['sku'],
            'initials' => $review['initials'],
            'store' => $review['store'],
            'marketplace' => $this->data->marketplace($review['marketplace']),
            'rating' => [
                'value' => $rating,
                'stars' => str_repeat('★', $rating).str_repeat('☆', 5 - $rating),
                'badge_class' => BadgeVariants::classes('light', $ratingColor, 'sm'),
            ],
            'rating_raw' => $rating,
            'text' => $review['text'],
            'author' => $review['author'],
            'answered' => $answered,
            'answer' => $answer,
            'status' => [
                'key' => $answered ? 'answered' : 'unanswered',
                'label' => __('mypolka.cabinet.reviews.statuses.'.($answered ? 'answered' : 'unanswered')),
                'badge_class' => BadgeVariants::classes('light', $statusColor, 'sm'),
            ],
            'published_at' => $review['published_at']->toDateTimeString(),
            'published_timestamp' => $review['published_at']->getTimestamp(),
            'published_formatted' => Format::dateTime($review['published_at']),
            'answered_at' => $answeredAt?->toDateTimeString(),
            'answered_at_formatted' => $answeredAt !== null ? Format::dateTime($answeredAt) : null,
            'photos' => (int) ($review['photos_amount'] ?? 0),
            'videos' => (int) ($review['videos_amount'] ?? 0),
        ];
    }

    private function initials(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];

        return mb_strtoupper(
            mb_substr($parts[0] ?? '', 0, 1).mb_substr($parts[1] ?? '', 0, 1),
        );
    }

    private function choice(string|array $options, int $seed): string
    {
        if (is_string($options)) {
            return $options;
        }

        if ($options === []) {
            return '';
        }

        return (string) $options[abs($seed) % count($options)];
    }
}
