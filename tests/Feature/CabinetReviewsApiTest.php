<?php

use App\Models\User;
use App\Support\Format;
use Carbon\CarbonImmutable;

test('guests cannot access the reviews APIs', function () {
    $this->getJson('/api/cabinet/reviews')->assertUnauthorized();
    $this->getJson('/api/cabinet/reviews/insights')->assertUnauthorized();
    $this->postJson('/api/cabinet/reviews/ozon:MUG-350:0/reply', ['answer' => 'Thanks'])->assertUnauthorized();
});

test('the reviews API returns scoped reviews with pagination and filters', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();
    $other = User::factory()->create();
    $other->seller()->create(['store_name' => 'Other Store']);
    createCabinetOrder($other, [
        'marketplace' => 'ozon',
        'ordered_at' => now()->subDays(4),
    ], [
        ['product_name' => 'Other Product', 'sku' => 'OTH-001', 'quantity' => 1, 'price' => 99],
    ]);

    $response = $this->actingAs($user)
        ->getJson('/api/cabinet/reviews?period=year')
        ->assertOk()
        ->assertJsonCount(10, 'data')
        ->assertJsonPath('meta.total', 12)
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonPath('meta.per_page', 10)
        ->assertJsonPath('state.sort', 'date')
        ->assertJsonPath('state.dir', 'desc')
        ->assertJsonPath('state.filters.rating', null)
        ->assertJsonPath('state.filters.answered', null);

    $rows = collect($response->json('data'));
    $row = $rows->first();

    expect($rows->pluck('sku'))->not->toContain('OTH-001')
        ->and($row['name'])->not->toBeEmpty()
        ->and($row['text'])->not->toBeEmpty()
        ->and($row['author'])->not->toBeEmpty()
        ->and($row['rating']['stars'])->toHaveLength(5)
        ->and($row['status']['key'])->toBeIn(['answered', 'unanswered'])
        ->and($row['published_formatted'])->not->toBeEmpty();

    $this->actingAs($user)
        ->getJson('/api/cabinet/reviews?period=year&per_page=10&page=2')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.current_page', 2)
        ->assertJsonPath('meta.from', 11)
        ->assertJsonPath('meta.to', 12);

    $this->actingAs($user)
        ->getJson('/api/cabinet/reviews?period=year&search=mug')
        ->assertOk()
        ->assertJsonCount(6, 'data')
        ->assertJsonPath('meta.total', 6);

    $this->actingAs($user)
        ->getJson('/api/cabinet/reviews?period=year&marketplace=ozon')
        ->assertOk()
        ->assertJsonPath('meta.total', 4)
        ->assertJsonPath('state.marketplace', 'ozon');

    $all = collect($this->actingAs($user)
        ->getJson('/api/cabinet/reviews?period=year&per_page=500')
        ->assertOk()
        ->json('data'));

    $rating = $all->first()['rating_raw'];
    $ratingRows = collect($this->actingAs($user)
        ->getJson('/api/cabinet/reviews?period=year&rating='.$rating.'&per_page=500')
        ->assertOk()
        ->json('data'));
    expect($ratingRows)->not->toBeEmpty()
        ->and($ratingRows->every(fn (array $row): bool => $row['rating_raw'] === $rating))->toBeTrue()
        ->and($ratingRows)->toHaveCount($all->where('rating_raw', $rating)->count());

    $unanswered = collect($this->actingAs($user)
        ->getJson('/api/cabinet/reviews?period=year&answered=unanswered&per_page=500')
        ->assertOk()
        ->json('data'));
    expect($unanswered)->not->toBeEmpty()
        ->and($unanswered->every(fn (array $row): bool => ! $row['answered']))->toBeTrue()
        ->and($unanswered)->toHaveCount($all->where('answered', false)->count());

    $sorted = $this->actingAs($user)
        ->getJson('/api/cabinet/reviews?period=year&per_page=500&sort=rating&dir=desc')
        ->assertOk();
    $ratings = array_column($sorted->json('data'), 'rating_raw');
    $sortedRatings = $ratings;
    rsort($sortedRatings);
    expect($ratings)->toBe($sortedRatings);
});

test('the reviews insights API matches the table and exposes rating distribution', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();
    $rows = collect($this->actingAs($user)
        ->getJson('/api/cabinet/reviews?period=year&per_page=500')
        ->assertOk()
        ->json('data'));
    $unanswered = $rows->where('answered', false)->count();
    $negative = $rows->whereIn('rating_raw', [1, 2])->count();
    $average = round($rows->avg('rating_raw'), 1);

    $response = $this->actingAs($user)
        ->getJson('/api/cabinet/reviews/insights?period=year')
        ->assertOk()
        ->assertJsonCount(4, 'data.cards')
        ->assertJsonCount(5, 'data.distribution')
        ->assertJsonPath('data.cards.0.key', 'total')
        ->assertJsonPath('data.cards.0.value', Format::number(12))
        ->assertJsonPath('data.cards.1.key', 'unanswered')
        ->assertJsonPath('data.cards.1.value', Format::number($unanswered))
        ->assertJsonPath('data.cards.2.key', 'average')
        ->assertJsonPath('data.cards.2.value', Format::number($average, 1))
        ->assertJsonPath('data.cards.3.key', 'negative')
        ->assertJsonPath('data.cards.3.value', Format::number($negative))
        ->assertJsonPath('data.distribution.0.rating', 5)
        ->assertJsonPath('data.distribution.4.rating', 1);

    $distribution = collect($response->json('data.distribution'));
    expect($distribution->sum('count'))->toBe(12)
        ->and($distribution->every(fn (array $row): bool => $row['color'] !== null))->toBeTrue();

    expect($distribution->sum('percent'))->toBeGreaterThanOrEqual(99.0)
        ->toBeLessThanOrEqual(101.0);

    $this->actingAs($user)
        ->getJson('/api/cabinet/reviews/insights?period=year&marketplace=ozon')
        ->assertOk()
        ->assertJsonPath('data.cards.0.value', Format::number(4))
        ->assertJsonPath('data.total', 4);
});

test('a seller can reply to a review and the reply survives in the session', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();
    $before = $this->actingAs($user)
        ->getJson('/api/cabinet/counters?period=year')
        ->assertOk()
        ->json('data.reviews');
    $review = collect($this->actingAs($user)
        ->getJson('/api/cabinet/reviews?period=year&answered=unanswered&per_page=500')
        ->assertOk()
        ->json('data'))->first();

    expect($review)->not->toBeNull()
        ->and($before)->toBeGreaterThan(0);

    $response = $this->actingAs($user)
        ->postJson(
            route('api.cabinet.reviews.reply', ['review' => $review['id']]).'?period=year',
            ['answer' => 'Thank you for the feedback!'],
        )
        ->assertOk()
        ->assertJsonPath('data.id', $review['id'])
        ->assertJsonPath('data.answer', 'Thank you for the feedback!');

    expect($response->json('counters.reviews'))->toBe($before - 1);

    $all = collect($this->actingAs($user)
        ->getJson('/api/cabinet/reviews?period=year&per_page=500')
        ->assertOk()
        ->json('data'));
    $updated = $all->firstWhere('id', $review['id']);

    expect($updated)->not->toBeNull()
        ->and($updated['answered'])->toBeTrue()
        ->and($updated['answer'])->toBe('Thank you for the feedback!')
        ->and($updated['status']['key'])->toBe('answered');

    $this->actingAs($user)
        ->getJson('/api/cabinet/reviews?period=year&answered=unanswered&per_page=500')
        ->assertOk()
        ->assertJsonPath('meta.total', $before - 1);

    $this->actingAs($user)
        ->getJson('/api/cabinet/counters?period=year')
        ->assertOk()
        ->assertJsonPath('data.reviews', $before - 1);
});

test('the reviews reply endpoint validates its input', function (array $payload, string $field) {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();
    $reviewId = $this->actingAs($user)
        ->getJson('/api/cabinet/reviews?period=year&per_page=500')
        ->assertOk()
        ->json('data.0.id');

    $this->actingAs($user)
        ->postJson(route('api.cabinet.reviews.reply', ['review' => $reviewId]).'?period=year', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'missing answer' => [[], 'answer'],
    'oversized answer' => [['answer' => str_repeat('a', 1001)], 'answer'],
]);

test('the reviews reply endpoint returns not found for an unknown review', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();

    $this->actingAs($user)
        ->postJson('/api/cabinet/reviews/missing-review/reply?period=year', ['answer' => 'Thanks'])
        ->assertNotFound();
});

test('the reviews API localizes its labels and review content', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();
    $rows = $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->getJson('/api/cabinet/reviews?period=year&answered=unanswered&per_page=500')
        ->assertOk();
    $data = collect($rows->json('data'));

    expect($data)->not->toBeEmpty()
        ->and($data->first()['status']['label'])->toBe('Ждёт ответа')
        ->and($data->first()['author'])->toStartWith('Покупатель')
        ->and($data->contains(fn (array $row): bool => preg_match('/[А-Яа-я]/u', $row['text']) === 1))->toBeTrue();

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->getJson('/api/cabinet/reviews/insights?period=year')
        ->assertOk()
        ->assertJsonPath('data.cards.0.label', 'Всего отзывов')
        ->assertJsonPath('data.cards.1.label', 'Ждут ответа')
        ->assertJsonPath('data.cards.2.label', 'Средняя оценка')
        ->assertJsonPath('data.cards.3.label', 'Негативные');
});
