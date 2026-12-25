<?php

use App\Support\Format;
use Carbon\CarbonImmutable;

test('guests cannot access the product cards APIs', function () {
    $this->getJson('/api/cabinet/product-cards')->assertUnauthorized();
    $this->getJson('/api/cabinet/product-cards/insights')->assertUnauthorized();
    $this->getJson('/api/cabinet/product-cards/ozon:MUG-350')->assertUnauthorized();
});

test('the product cards insights return summary cards and quality distribution', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();

    $this->actingAs($user)
        ->getJson('/api/cabinet/product-cards/insights?period=month')
        ->assertOk()
        ->assertJsonCount(4, 'data.cards')
        ->assertJsonPath('data.cards.0.key', 'cards')
        ->assertJsonPath('data.cards.0.value', Format::number(6))
        ->assertJsonPath('data.donut.total', Format::number(6).' cards')
        ->assertJsonPath('data.donut.title', 'Card quality')
        ->assertJsonPath('data.details.title', 'Top issues');

    $insights = $this->actingAs($user)
        ->getJson('/api/cabinet/product-cards/insights?period=month')
        ->assertOk();

    expect($insights->json('data.donut.segments'))->not->toBeEmpty()
        ->and($insights->json('data.details.items'))->not->toBeEmpty();

    $this->actingAs($user)
        ->getJson('/api/cabinet/product-cards/insights?period=month&marketplace=ozon')
        ->assertOk()
        ->assertJsonPath('data.cards.0.value', Format::number(2))
        ->assertJsonPath('data.donut.total', Format::number(2).' cards');
});

test('the product cards API returns quality rows with search, sort, filters and pagination', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();
    createCabinetOrder($user, [
        'marketplace' => 'ozon',
        'ordered_at' => now()->subDays(2),
    ], [
        ['product_name' => 'Phone Case', 'sku' => 'PHN-CSE', 'quantity' => 1, 'price' => 590],
    ]);

    $response = $this->actingAs($user)
        ->getJson('/api/cabinet/product-cards?period=month&per_page=500')
        ->assertOk()
        ->assertJsonPath('meta.total', 9)
        ->assertJsonPath('state.filters.status', null)
        ->assertJsonPath('state.filters.missing', null);

    $rows = collect($response->json('data'));
    $mug = $rows->first(fn (array $row): bool => $row['id'] === 'ozon:MUG-350');

    expect($mug)->not->toBeNull()
        ->and($mug['completeness_raw'])->toBeInt()
        ->and($mug['rating_raw'])->toBeInt()
        ->and($mug['status']['key'])->toBeIn(['good', 'average', 'bad'])
        ->and($mug['issues_raw'])->toBeInt()
        ->and($mug['missing_keys'])->toBeArray();

    $missingBrand = collect($this->actingAs($user)
        ->getJson('/api/cabinet/product-cards?period=month&missing=brand&per_page=500')
        ->assertOk()
        ->json('data'));

    expect($missingBrand)->not->toBeEmpty()
        ->and($missingBrand->every(fn (array $row): bool => in_array('brand', $row['missing_keys'], true)))->toBeTrue();

    $statusKey = $rows->first()['status']['key'];
    $filtered = collect($this->actingAs($user)
        ->getJson('/api/cabinet/product-cards?period=month&status='.$statusKey.'&per_page=500')
        ->assertOk()
        ->json('data'));

    expect($filtered)->not->toBeEmpty()
        ->and($filtered->every(fn (array $row): bool => $row['status']['key'] === $statusKey))->toBeTrue();

    $this->actingAs($user)
        ->getJson('/api/cabinet/product-cards?period=month&search=mug&per_page=500')
        ->assertOk()
        ->assertJsonCount(3, 'data');

    $this->actingAs($user)
        ->getJson('/api/cabinet/product-cards?period=month&sort=completeness&dir=asc&per_page=500')
        ->assertOk()
        ->assertJsonPath('state.sort', 'completeness');

    $this->actingAs($user)
        ->getJson('/api/cabinet/product-cards?period=month&per_page=10&page=99')
        ->assertOk()
        ->assertJsonCount(9, 'data')
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('meta.last_page', 1)
        ->assertJsonPath('meta.total', 9)
        ->assertJsonPath('meta.from', 1)
        ->assertJsonPath('meta.to', 9);
});

test('the product card detail returns checklist, hints and content metadata', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();

    $response = $this->actingAs($user)
        ->getJson('/api/cabinet/product-cards/ozon:MUG-350?period=month')
        ->assertOk()
        ->assertJsonPath('data.name', 'Nordic Mug')
        ->assertJsonPath('data.quality.status.key', fn ($value) => in_array($value, ['good', 'average', 'bad'], true))
        ->assertJsonCount(9, 'data.quality.checks')
        ->assertJsonPath('data.content.brand', 'Nordic Home')
        ->assertJsonPath('data.content.price', Format::currency(500));

    expect($response->json('data.quality.hints'))->toBeArray()
        ->and($response->json('data.quality.checks.0.label'))->not->toBeEmpty();

    $this->actingAs($user)
        ->getJson('/api/cabinet/product-cards/unknown:SKU?period=month')
        ->assertNotFound();
});

test('the product cards API validates its filters and localizes its labels', function (array $query, string $field) {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();

    $this->actingAs($user)
        ->getJson('/api/cabinet/product-cards?'.http_build_query($query))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'unknown status' => [['status' => 'excellent'], 'status'],
    'unknown missing field' => [['missing' => 'price'], 'missing'],
    'unknown sort' => [['sort' => 'bogus'], 'sort'],
    'unknown direction' => [['dir' => 'sideways'], 'dir'],
    'invalid page' => [['page' => 0], 'page'],
    'invalid per page' => [['per_page' => 15], 'per_page'],
    'oversized search' => [['search' => str_repeat('a', 101)], 'search'],
]);

test('the product cards API localizes its labels in Russian', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->getJson('/api/cabinet/product-cards/insights?period=month')
        ->assertOk()
        ->assertJsonPath('data.cards.0.label', 'Карточек')
        ->assertJsonPath('data.donut.title', 'Качество карточек');
});
