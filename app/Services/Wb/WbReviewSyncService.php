<?php

namespace App\Services\Wb;

use App\Models\MarketplaceReview;
use App\Models\MarketplaceReviewComment;
use App\Models\Product;
use App\Models\Seller;
use App\Services\Sync\SyncRecorder;
use App\Support\Sync\SyncErrorCategory;
use Carbon\CarbonImmutable;

/**
 * Loads Wildberries feedbacks and stores seller answers as review comments.
 */
class WbReviewSyncService
{
    private const PAGE_SIZE = 500;

    /**
     * @return array{records: int, synced_at: string}
     */
    public function sync(Seller $store, ?SyncRecorder $recorder = null): array
    {
        if ($store->marketplace !== 'wildberries' || $store->data_source !== 'wb') {
            throw new WbApiException(0, __('mypolka.stores.syncCatalog.unsupported'));
        }

        if (blank($store->api_key)) {
            throw new WbApiException(0, __('mypolka.stores.connection.missingCredentials'));
        }

        $now = CarbonImmutable::now();
        $lookback = max(1, (int) config('wb.sync.types.reviews.lookback_days', 30));
        $incremental = max(1, (int) config('wb.sync.types.reviews.incremental_days', 3));
        $fullRefresh = $recorder?->isReconciliation()
            || $store->reviews_synced_at === null
            || (bool) $store->reviews_unavailable;
        $from = $fullRefresh
            ? $now->subDays($lookback)->startOfDay()
            : CarbonImmutable::instance($store->reviews_synced_at)->subDays($incremental)->startOfDay();
        $to = $now;

        try {
            $client = new WbClient($store, $recorder, false);
            $products = Product::query()
                ->where('seller_id', $store->id)
                ->where('marketplace', 'wildberries')
                ->get()
                ->keyBy(fn (Product $product): string => (string) ($product->sku ?: $product->external_product_id));
            $records = $this->syncFeedbacks($client, $store, $from, $to, $products, $now);

            $store->forceFill([
                'reviews_synced_at' => $now,
                'reviews_unavailable' => false,
                'reviews_unavailable_reason' => null,
            ])->save();

            return [
                'records' => $records,
                'synced_at' => $now->toDateTimeString(),
            ];
        } catch (WbApiException $exception) {
            if ($exception->status === 403) {
                $category = SyncErrorCategory::classify(
                    403,
                    $exception->getMessage(),
                    $exception->method ?: '/api/v1/feedbacks',
                );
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
                    $exception->method ?: '/api/v1/feedbacks',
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

    /**
     * @param  \Illuminate\Support\Collection<string, Product>  $products
     */
    private function syncFeedbacks(
        WbClient $client,
        Seller $store,
        CarbonImmutable $from,
        CarbonImmutable $to,
        $products,
        CarbonImmutable $now,
    ): int {
        $filters = [
            'dateFrom' => (string) $from->getTimestamp(),
            'dateTo' => (string) $to->getTimestamp(),
        ];
        $seen = [];
        $records = 0;

        foreach ([false, true] as $answered) {
            $skip = 0;
            $pages = 0;

            do {
                $result = $client->feedbacks($answered, self::PAGE_SIZE, $skip, $filters);
                $page = $result['feedbacks'];

                foreach ($page as $payload) {
                    if (! is_array($payload)) {
                        continue;
                    }

                    $externalId = (string) ($payload['id'] ?? '');

                    if ($externalId === '' || isset($seen[$externalId])) {
                        continue;
                    }

                    $this->upsertReview($store, $externalId, $payload, $products, $now);
                    $seen[$externalId] = true;
                    $records++;
                }

                $count = count($page);
                $skip += $count;
                $pages++;
            } while ($count === self::PAGE_SIZE && $pages < 1000);
        }

        return $records;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  \Illuminate\Support\Collection<string, Product>  $products
     */
    private function upsertReview(
        Seller $store,
        string $externalId,
        array $payload,
        $products,
        CarbonImmutable $now,
    ): MarketplaceReview {
        $productDetails = is_array($payload['productDetails'] ?? null) ? $payload['productDetails'] : [];
        $sku = isset($productDetails['nmId']) && $productDetails['nmId'] !== ''
            ? (string) $productDetails['nmId']
            : (isset($payload['nmId']) && $payload['nmId'] !== '' ? (string) $payload['nmId'] : null);
        $product = $sku !== null ? $products->get($sku) : null;
        $productName = isset($productDetails['productName']) && $productDetails['productName'] !== ''
            ? (string) $productDetails['productName']
            : $product?->name;
        $answer = $payload['answer'] ?? null;
        $answered = $answer !== null && $answer !== [];
        $answerText = is_array($answer)
            ? (filled($answer['text'] ?? null) ? (string) $answer['text'] : null)
            : (is_string($answer) && $answer !== '' ? $answer : null);
        $answerDate = $this->date(
            is_array($answer)
                ? ($answer['date'] ?? $answer['createdDate'] ?? null)
                : null,
        );

        if ($answered && $answerDate === null) {
            $existingAnswerDate = MarketplaceReview::query()
                ->where('seller_id', $store->id)
                ->where('marketplace', 'wildberries')
                ->where('external_review_id', $externalId)
                ->value('answer_published_at');
            $answerDate = $this->date($existingAnswerDate);
        }
        $photoLinks = is_array($payload['photoLinks'] ?? null)
            ? $payload['photoLinks']
            : (is_array($payload['photos'] ?? null) ? $payload['photos'] : []);
        $video = is_array($payload['video'] ?? null) ? $payload['video'] : [];
        $videoCount = filled($video['link'] ?? null) ? 1 : 0;

        $review = MarketplaceReview::query()->updateOrCreate(
            [
                'seller_id' => $store->id,
                'marketplace' => 'wildberries',
                'external_review_id' => $externalId,
            ],
            [
                'sku' => $sku,
                'product_name' => $productName,
                'rating' => max(0, min(5, (int) ($payload['productValuation'] ?? 0))),
                'text' => isset($payload['text']) ? (string) $payload['text'] : null,
                'status' => isset($payload['state']) ? (string) $payload['state'] : null,
                'order_status' => isset($payload['orderStatus']) ? (string) $payload['orderStatus'] : null,
                'photos_amount' => count($photoLinks),
                'videos_amount' => $videoCount,
                'comments_amount' => $answered ? 1 : 0,
                'is_rating_participant' => (bool) ($payload['isRatingParticipant'] ?? false),
                'answered' => $answered,
                'answer_text' => $answerText,
                'answer_published_at' => $answerDate,
                'published_at' => $this->date($payload['createdDate'] ?? null),
                'raw_payload' => $payload,
                'synced_at' => $now,
            ],
        );

        if ($answered) {
            MarketplaceReviewComment::query()->updateOrCreate(
                [
                    'seller_id' => $store->id,
                    'marketplace' => 'wildberries',
                    'external_comment_id' => $externalId.':answer',
                ],
                [
                    'review_id' => $review->getKey(),
                    'is_owner' => true,
                    'is_published' => true,
                    'is_official' => false,
                    'is_rejected' => false,
                    'text' => $answerText,
                    'published_at' => $answerDate,
                    'raw_payload' => is_array($answer) ? $answer : ['text' => $answerText],
                    'synced_at' => $now,
                ],
            );
        } else {
            $review->comments()->delete();
        }

        return $review;
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return CarbonImmutable::parse($value);
    }
}
