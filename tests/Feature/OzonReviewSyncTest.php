<?php

use App\Models\MarketplaceReview;
use App\Models\MarketplaceReviewComment;
use App\Models\Product;
use App\Models\Seller;
use App\Models\SyncRun;
use App\Models\User;
use App\Services\Ozon\OzonSyncDispatcher;
use App\Services\Ozon\OzonSyncRunner;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

function stage44Store(User $user, array $overrides = []): Seller
{
    return $user->stores()->create(array_merge([
        'store_name' => 'Ozon Reviews Store',
        'marketplace' => 'ozon',
        'data_source' => 'ozon',
        'client_id' => '1000001',
        'api_key' => 'mock-ozon-api-key',
        'connection_status' => 'connected',
        'reviews_unavailable' => false,
    ], $overrides));
}

function stage44Product(Seller $store, string $sku, string $name, array $overrides = []): Product
{
    return Product::query()->create(array_merge([
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'external_product_id' => 'stage44-'.$sku,
        'offer_id' => $sku,
        'sku' => $sku,
        'name' => $name,
        'price' => 1000,
        'currency' => 'RUB',
        'stock_available' => 10,
        'status' => 'active',
        'is_present' => true,
        'archived' => false,
        'has_photo' => true,
    ], $overrides));
}

function stage44Review(string $id, string $sku, array $overrides = []): array
{
    return array_merge([
        'id' => $id,
        'sku' => $sku,
        'rating' => 5,
        'text' => 'Great product',
        'published_at' => '2026-12-20T10:00:00Z',
        'status' => 'NEW',
        'order_status' => 'DELIVERED',
        'photos_amount' => 1,
        'videos_amount' => 0,
        'comments_amount' => 0,
        'is_rating_participant' => true,
    ], $overrides);
}

function stage44Comment(string $id, string $text, bool $owner = true, bool $published = true): array
{
    return [
        'id' => $id,
        'published_at' => '2026-12-21T12:00:00Z',
        'text' => $text,
        'is_owner' => $owner,
        'is_published' => $published,
        'is_official' => false,
        'is_rejected' => false,
    ];
}

function fakeStage44Reviews(
    array $reviews,
    array $commentsByReview = [],
    array $createResponse = ['comment_id' => 'RC-NEW'],
): void {
    Http::fake([
        '*/v2/review/list' => Http::response([
            'reviews' => $reviews,
            'has_next' => false,
            'last_id' => '',
        ]),
        '*/v1/review/comment/list' => function (Request $request) use ($commentsByReview) {
            $reviewId = (string) ($request->data()['review_id'] ?? '');
            $comments = $commentsByReview[$reviewId] ?? [];

            return Http::response([
                'comments' => $comments,
                'offset' => count($comments),
            ]);
        },
        '*/v1/review/comment/create' => Http::response($createResponse),
    ]);
}

function stage44RunReviews(Seller $store): SyncRun
{
    Queue::fake();
    $run = app(OzonSyncDispatcher::class)->dispatch($store, 'reviews', 'manual');
    app(OzonSyncRunner::class)->run($run, 1, 1);

    return $run->fresh();
}

test('the Ozon reviews sync stores reviews, comments and product names and feeds the Reviews API', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC'));
    config(['ozon.sync.rate_limit.enabled' => false]);

    $user = User::factory()->create();
    $store = stage44Store($user);
    stage44Product($store, 'MUG-350', 'Nordic Mug');
    stage44Product($store, 'PHN-CSE', 'Phone Case');

    fakeStage44Reviews(
        [
            stage44Review('RV-1001', 'MUG-350', [
                'rating' => 4,
                'text' => 'The mug is nice',
                'status' => 'NEW',
                'comments_amount' => 1,
                'photos_amount' => 2,
                'videos_amount' => 1,
            ]),
            stage44Review('RV-1002', 'PHN-CSE', [
                'rating' => 2,
                'text' => 'The case is scratched',
                'status' => 'VIEWED',
                'published_at' => '2026-12-19T09:00:00Z',
            ]),
        ],
        [
            'RV-1001' => [
                stage44Comment('RC-1001', 'Thank you for the review!'),
            ],
        ],
    );

    $run = stage44RunReviews($store);

    expect($run->status)->toBe(SyncRun::STATUS_SUCCESS)
        ->and($run->records)->toBe(3)
        ->and(MarketplaceReview::query()->count())->toBe(2)
        ->and(MarketplaceReviewComment::query()->count())->toBe(1)
        ->and($store->fresh()->reviews_unavailable)->toBeFalse()
        ->and($store->fresh()->reviews_synced_at)->not->toBeNull();

    $answered = MarketplaceReview::query()->where('external_review_id', 'RV-1001')->firstOrFail();
    $unanswered = MarketplaceReview::query()->where('external_review_id', 'RV-1002')->firstOrFail();

    expect($answered->product_name)->toBe('Nordic Mug')
        ->and($answered->sku)->toBe('MUG-350')
        ->and($answered->rating)->toBe(4)
        ->and($answered->text)->toBe('The mug is nice')
        ->and($answered->status)->toBe('NEW')
        ->and($answered->order_status)->toBe('DELIVERED')
        ->and($answered->photos_amount)->toBe(2)
        ->and($answered->videos_amount)->toBe(1)
        ->and($answered->answered)->toBeTrue()
        ->and($answered->answer_text)->toBe('Thank you for the review!')
        ->and($unanswered->product_name)->toBe('Phone Case')
        ->and($unanswered->answered)->toBeFalse()
        ->and($unanswered->answer_text)->toBeNull();

    $comment = MarketplaceReviewComment::query()->firstOrFail();

    expect($comment->external_comment_id)->toBe('RC-1001')
        ->and($comment->is_owner)->toBeTrue()
        ->and($comment->is_published)->toBeTrue()
        ->and($comment->review_id)->toBe($answered->id);

    $response = $this->actingAs($user)
        ->getJson('/api/cabinet/reviews?period=year&per_page=500')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 2);

    $rows = collect($response->json('data'));
    $row = $rows->firstWhere('id', 'RV-1001');

    expect($row['name'])->toBe('Nordic Mug')
        ->and($row['author'])->toBe('Ozon customer')
        ->and($row['answered'])->toBeTrue()
        ->and($row['answer'])->toBe('Thank you for the review!')
        ->and($row['status']['key'])->toBe('answered')
        ->and($row['photos'])->toBe(2)
        ->and($row['videos'])->toBe(1)
        ->and($rows->firstWhere('id', 'RV-1002')['answered'])->toBeFalse();

    $insights = $this->actingAs($user)
        ->getJson('/api/cabinet/reviews/insights?period=year')
        ->assertOk()
        ->assertJsonPath('data.unavailable', false)
        ->assertJsonPath('data.total', 2)
        ->assertJsonPath('data.cards.0.value', '2');

    expect($insights->json('data.cards.1.value'))->toBe('1');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'http://mock-ozon:8090/v1/review/comment/list'
        && ($request->data()['review_id'] ?? null) === 'RV-1001');
    Http::assertNotSent(fn (Request $request): bool => $request->url() === 'http://mock-ozon:8090/v1/review/comment/list'
        && ($request->data()['review_id'] ?? null) === 'RV-1002');
});

test('a seller can reply to a synced Ozon review and the answer is stored locally', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC'));
    config(['ozon.sync.rate_limit.enabled' => false]);

    $user = User::factory()->create();
    $store = stage44Store($user);
    stage44Product($store, 'MUG-350', 'Nordic Mug');

    fakeStage44Reviews(
        [
            stage44Review('RV-1002', 'MUG-350', ['comments_amount' => 0]),
        ],
    );
    stage44RunReviews($store);

    Http::fake([
        '*/v1/review/comment/create' => Http::response(['comment_id' => 'RC-NEW']),
        '*/v1/review/comment/list' => Http::response(['comments' => [], 'offset' => 0]),
    ]);

    $this->actingAs($user)
        ->postJson(route('api.cabinet.reviews.reply', ['review' => 'RV-1002']).'?period=year', [
            'answer' => 'Thank you for the feedback!',
        ])
        ->assertOk()
        ->assertJsonPath('data.id', 'RV-1002')
        ->assertJsonPath('data.answer', 'Thank you for the feedback!');

    $review = MarketplaceReview::query()->where('external_review_id', 'RV-1002')->firstOrFail();

    expect($review->answered)->toBeTrue()
        ->and($review->answer_text)->toBe('Thank you for the feedback!')
        ->and($review->status)->toBe('PROCESSED')
        ->and($review->comments_amount)->toBe(1)
        ->and(MarketplaceReviewComment::query()->where('external_comment_id', 'RC-NEW')->exists())->toBeTrue();

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === 'http://mock-ozon:8090/v1/review/comment/create'
        && $request->data()['review_id'] === 'RV-1002'
        && $request->data()['text'] === 'Thank you for the feedback!'
        && $request->data()['mark_review_as_processed'] === true);

    $rows = collect($this->actingAs($user)
        ->getJson('/api/cabinet/reviews?period=year&per_page=500')
        ->assertOk()
        ->json('data'));

    expect($rows->first()['answered'])->toBeTrue()
        ->and($rows->first()['answer'])->toBe('Thank you for the feedback!');
});

test('a review subscription 403 keeps the sync successful and marks Reviews unavailable', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC'));
    config(['ozon.sync.rate_limit.enabled' => false]);

    $user = User::factory()->create();
    $store = stage44Store($user);

    Http::fake([
        '*/v2/review/list' => Http::response([
            'code' => 7,
            'message' => 'REVIEWS_SUBSCRIPTION_REQUIRED',
            'details' => [],
        ], 403),
    ]);

    $run = stage44RunReviews($store);

    expect($run->status)->toBe(SyncRun::STATUS_SUCCESS)
        ->and($run->records)->toBe(0)
        ->and($run->errors()->count())->toBe(0)
        ->and($store->fresh()->reviews_unavailable)->toBeTrue()
        ->and($store->fresh()->reviews_unavailable_reason)->toBe('subscription')
        ->and($store->fresh()->reviews_synced_at)->toBeNull()
        ->and(MarketplaceReview::query()->count())->toBe(0);

    $this->actingAs($user)
        ->getJson('/api/cabinet/reviews/insights?period=year')
        ->assertOk()
        ->assertJsonPath('data.unavailable', true)
        ->assertJsonPath('data.unavailable_reason', 'subscription')
        ->assertJsonPath('data.unavailable_message', __('mypolka.cabinet.reviews.availability.reasons.subscription'))
        ->assertJsonPath('data.total', 0);

    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/v1/review/comment/list'));
});

test('the Ozon scheduler dispatches reviews after the other sync types', function () {
    Queue::fake();
    $user = User::factory()->create();
    $store = stage44Store($user);

    foreach (['catalog', 'prices', 'stocks', 'orders', 'returns', 'finance', 'advertising'] as $type) {
        $run = SyncRun::query()->create([
            'seller_id' => $store->id,
            'marketplace' => 'ozon',
            'type' => $type,
            'mode' => 'initial',
            'status' => SyncRun::STATUS_SUCCESS,
            'records' => 1,
            'started_at' => now(),
            'finished_at' => now(),
        ]);
        $run->forceFill(['created_at' => now()])->save();
    }

    $this->artisan('ozon:sync-dispatch')->assertSuccessful();

    $reviews = SyncRun::query()
        ->where('seller_id', $store->id)
        ->where('type', 'reviews')
        ->first();

    expect($reviews)->not->toBeNull()
        ->and($reviews->status)->toBe(SyncRun::STATUS_QUEUED);
});

test('a failed Ozon review reply returns a translated API error', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC'));

    $user = User::factory()->create();
    $store = stage44Store($user);
    $review = MarketplaceReview::query()->create([
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'external_review_id' => 'RV-2000',
        'sku' => 'MUG-350',
        'product_name' => 'Nordic Mug',
        'rating' => 5,
        'text' => 'Great',
        'status' => 'NEW',
        'order_status' => 'DELIVERED',
        'published_at' => now()->subDay(),
    ]);

    Http::fake([
        '*/v1/review/comment/create' => Http::response(['message' => 'Ozon is unavailable'], 500),
    ]);

    $this->actingAs($user)
        ->postJson(route('api.cabinet.reviews.reply', ['review' => 'RV-2000']).'?period=year', [
            'answer' => 'Thanks',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('message', __('mypolka.cabinet.reviews.reply.failed'));

    expect($review->fresh()->answered)->toBeFalse();
});

test('the Ozon reviews sync follows the review list cursor across pages', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC'));

    $user = User::factory()->create();
    $store = stage44Store($user);
    stage44Product($store, 'MUG-350', 'Nordic Mug');

    Http::fake([
        '*/v2/review/list' => function (Request $request) {
            if (($request->data()['last_id'] ?? '') === '') {
                return Http::response([
                    'reviews' => [stage44Review('RV-3001', 'MUG-350')],
                    'has_next' => true,
                    'last_id' => 'cursor-1',
                ]);
            }

            return Http::response([
                'reviews' => [stage44Review('RV-3002', 'MUG-350')],
                'has_next' => false,
                'last_id' => '',
            ]);
        },
    ]);

    $run = stage44RunReviews($store);

    expect($run->status)->toBe(SyncRun::STATUS_SUCCESS)
        ->and(MarketplaceReview::query()->count())->toBe(2);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/v2/review/list')
        && ($request->data()['last_id'] ?? '') === 'cursor-1');
});
