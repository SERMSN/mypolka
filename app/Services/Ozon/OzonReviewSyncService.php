<?php

namespace App\Services\Ozon;

use App\Models\MarketplaceReview;
use App\Models\MarketplaceReviewComment;
use App\Models\Product;
use App\Models\Seller;
use App\Services\Sync\SyncRecorder;
use App\Support\Sync\SyncErrorCategory;
use Carbon\CarbonImmutable;

/**
 * Loads Ozon reviews and their comments into the local review tables.
 */
class OzonReviewSyncService
{
    private const REVIEW_PAGE_SIZE = 100;

    private const COMMENT_PAGE_SIZE = 100;

    /**
     * @return array{records: int, synced_at: string}
     */
    public function sync(Seller $store, ?SyncRecorder $recorder = null): array
    {
        if ($store->marketplace !== 'ozon' || $store->data_source !== 'ozon') {
            throw new OzonApiException(0, __('mypolka.stores.syncCatalog.unsupported'));
        }

        if (blank($store->client_id) || blank($store->api_key)) {
            throw new OzonApiException(0, __('mypolka.stores.connection.missingCredentials'));
        }

        $now = CarbonImmutable::now();
        $lookback = max(1, (int) config('ozon.sync.types.reviews.lookback_days', 365));
        $incremental = max(1, (int) config('ozon.sync.types.reviews.incremental_days', 3));
        $fullRefresh = $recorder?->isReconciliation()
            || $store->reviews_synced_at === null
            || (bool) $store->reviews_unavailable;
        $from = $fullRefresh
            ? $now->subDays($lookback)->startOfDay()
            : CarbonImmutable::instance($store->reviews_synced_at)->subDays($incremental)->startOfDay();
        $to = $now;

        try {
            $client = new OzonClient($store, null, $recorder, false);
            $records = $this->syncReviews($client, $store, $from, $to, $now);

            $store->forceFill([
                'reviews_synced_at' => $now,
                'reviews_unavailable' => false,
                'reviews_unavailable_reason' => null,
            ])->save();

            return [
                'records' => $records,
                'synced_at' => $now->toDateTimeString(),
            ];
        } catch (OzonApiException $exception) {
            if ($exception->status === 403) {
                $category = SyncErrorCategory::classify(403, $exception->getMessage(), '/v2/review/list');
                $store->forceFill([
                    'reviews_unavailable' => true,
                    'reviews_unavailable_reason' => $category->value,
                ])->save();

                if (in_array($category, [SyncErrorCategory::Subscription, SyncErrorCategory::Permission], true)) {
                    return [
                        'records' => 0,
                        'synced_at' => $now->toDateTimeString(),
                    ];
                }

                $recorder?->error(
                    $exception->method ?: '/v2/review/list',
                    null,
                    403,
                    $exception->getMessage(),
                );

                throw $exception;
            }

            $recorder?->error(
                $exception->method ?: 'sync',
                null,
                $exception->status,
                $exception->getMessage(),
            );

            throw $exception;
        }
    }

    private function syncReviews(
        OzonClient $client,
        Seller $store,
        CarbonImmutable $from,
        CarbonImmutable $to,
        CarbonImmutable $now,
    ): int {
        $products = Product::query()
            ->where('seller_id', $store->id)
            ->where('marketplace', 'ozon')
            ->get()
            ->keyBy(fn (Product $product): string => (string) $product->sku);
        $filters = [
            'published_from' => $from->utc()->toIso8601String(),
            'published_to' => $to->utc()->toIso8601String(),
        ];
        $lastId = null;
        $records = 0;
        $seen = [];
        $reviews = [];

        for ($page = 0; $page < 1000; $page++) {
            $result = $client->reviews($filters, self::REVIEW_PAGE_SIZE, $lastId);

            foreach ($result['reviews'] as $payload) {
                if (! is_array($payload)) {
                    continue;
                }

                $externalId = (string) ($payload['id'] ?? '');

                if ($externalId === '' || isset($seen[$externalId])) {
                    continue;
                }

                $review = $this->upsertReview($store, $payload, $products, $now);
                $seen[$externalId] = true;
                $reviews[] = $review;
                $records++;
            }

            $lastId = $result['last_id'];

            if (! $result['has_next'] || $lastId === '') {
                break;
            }
        }

        foreach ($reviews as $review) {
            $records += $this->syncComments($client, $store, $review, $now);
        }

        return $records;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  \Illuminate\Support\Collection<string, Product>  $products
     */
    private function upsertReview(
        Seller $store,
        array $payload,
        $products,
        CarbonImmutable $now,
    ): MarketplaceReview {
        $externalId = (string) $payload['id'];
        $sku = isset($payload['sku']) ? (string) $payload['sku'] : null;
        $productName = $sku !== null ? $products->get($sku)?->name : null;

        return MarketplaceReview::query()->updateOrCreate(
            [
                'seller_id' => $store->id,
                'marketplace' => 'ozon',
                'external_review_id' => $externalId,
            ],
            [
                'sku' => $sku,
                'product_name' => $productName,
                'rating' => max(0, min(5, (int) ($payload['rating'] ?? 0))),
                'text' => isset($payload['text']) ? (string) $payload['text'] : null,
                'status' => isset($payload['status']) ? (string) $payload['status'] : null,
                'order_status' => isset($payload['order_status']) ? (string) $payload['order_status'] : null,
                'photos_amount' => max(0, (int) ($payload['photos_amount'] ?? 0)),
                'videos_amount' => max(0, (int) ($payload['videos_amount'] ?? 0)),
                'comments_amount' => max(0, (int) ($payload['comments_amount'] ?? 0)),
                'is_rating_participant' => (bool) ($payload['is_rating_participant'] ?? false),
                'published_at' => $this->date($payload['published_at'] ?? null),
                'raw_payload' => $payload,
                'synced_at' => $now,
            ],
        );
    }

    private function syncComments(
        OzonClient $client,
        Seller $store,
        MarketplaceReview $review,
        CarbonImmutable $now,
    ): int {
        if ((int) $review->comments_amount <= 0) {
            $review->comments()->delete();
            $this->refreshAnswered($review);

            return 0;
        }

        $seen = [];
        $stored = 0;
        $offset = 0;

        for ($page = 0; $page < 1000; $page++) {
            $result = $client->reviewComments(
                $review->external_review_id,
                [],
                self::COMMENT_PAGE_SIZE,
                $offset,
            );
            $comments = $result['comments'];

            if ($comments === []) {
                break;
            }

            foreach ($comments as $comment) {
                if (! is_array($comment)) {
                    continue;
                }

                $commentId = (string) ($comment['id'] ?? '');

                if ($commentId === '') {
                    continue;
                }

                $seen[$commentId] = true;
                $stored++;

                MarketplaceReviewComment::query()->updateOrCreate(
                    [
                        'seller_id' => $store->id,
                        'marketplace' => 'ozon',
                        'external_comment_id' => $commentId,
                    ],
                    [
                        'review_id' => $review->getKey(),
                        'is_owner' => (bool) ($comment['is_owner'] ?? false),
                        'is_published' => (bool) ($comment['is_published'] ?? false),
                        'is_official' => (bool) ($comment['is_official'] ?? false),
                        'is_rejected' => (bool) ($comment['is_rejected'] ?? false),
                        'text' => isset($comment['text']) ? (string) $comment['text'] : null,
                        'published_at' => $this->date($comment['published_at'] ?? null),
                        'raw_payload' => $comment,
                        'synced_at' => $now,
                    ],
                );
            }

            $nextOffset = (int) $result['offset'];

            if ($nextOffset <= $offset || count($comments) < self::COMMENT_PAGE_SIZE) {
                break;
            }

            $offset = $nextOffset;
        }

        if ($seen === []) {
            $review->comments()->delete();
        } else {
            $review->comments()
                ->whereNotIn('external_comment_id', array_keys($seen))
                ->delete();
        }

        $this->refreshAnswered($review);

        return $stored;
    }

    private function refreshAnswered(MarketplaceReview $review): void
    {
        $latest = $review->comments()
            ->where('is_owner', true)
            ->where('is_published', true)
            ->where('is_rejected', false)
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->first();

        $review->forceFill([
            'answered' => $latest !== null,
            'answer_text' => $latest?->text,
            'answer_published_at' => $latest?->published_at,
            'comments_amount' => $review->comments()->count(),
        ])->save();
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return CarbonImmutable::parse($value);
    }
}
