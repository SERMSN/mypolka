<?php

use App\Models\User;
use App\Support\Format;
use Carbon\CarbonImmutable;

test('guests cannot access the prices APIs', function () {
    $this->getJson('/api/cabinet/prices')->assertUnauthorized();
    $this->getJson('/api/cabinet/prices/insights')->assertUnauthorized();
    $this->getJson('/api/cabinet/prices/ozon:MUG-350/history')->assertUnauthorized();
});

test('the prices API returns scoped listings with current prices and period history', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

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
        ->getJson('/api/cabinet/prices?period=month')
        ->assertOk()
        ->assertJsonCount(6, 'data')
        ->assertJsonPath('meta.total', 6)
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('state.sort', 'name')
        ->assertJsonPath('state.dir', 'asc')
        ->assertJsonPath('state.period', 'month');

    $rows = collect($response->json('data'));
    expect($rows->pluck('sku'))->not->toContain('OTH-001')
        ->and($rows->every(fn (array $row): bool => str_contains($row['store'], 'Marketing Store')))->toBeTrue()
        ->and($rows->every(fn (array $row): bool => $row['price_raw'] > 0))->toBeTrue()
        ->and($rows->every(fn (array $row): bool => $row['min_raw'] <= $row['price_raw'] && $row['max_raw'] >= $row['price_raw']))->toBeTrue();

    $mug = $rows->first(fn (array $row): bool => $row['sku'] === 'MUG-350');
    expect($mug['price'])->toBe(Format::currency(500))
        ->and($mug['marketplace']['label'])->toBe('Ozon')
        ->and($mug['change'])->toContain('%')
        ->and($mug['updated'])->not->toBeEmpty();

    $this->actingAs($user)
        ->getJson('/api/cabinet/prices?period=month&search=mug')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('meta.total', 3);

    $sorted = $this->actingAs($user)
        ->getJson('/api/cabinet/prices?period=month&sort=price&dir=asc')
        ->assertOk();
    expect($sorted->json('data.0.price_raw'))->toEqual(500.0)
        ->and($sorted->json('data.5.price_raw'))->toEqual(1000.0);

    $this->actingAs($user)
        ->getJson('/api/cabinet/prices?period=month&per_page=10&page=99')
        ->assertOk()
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('meta.total', 6);
});

test('the prices API applies period changes and marketplace filters', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();
    $short = collect($this->actingAs($user)
        ->getJson('/api/cabinet/prices?period=7d')
        ->assertOk()
        ->json('data'))->first(fn (array $row): bool => $row['id'] === 'ozon:MUG-350');
    $year = collect($this->actingAs($user)
        ->getJson('/api/cabinet/prices?period=year')
        ->assertOk()
        ->json('data'))->first(fn (array $row): bool => $row['id'] === 'ozon:MUG-350');

    expect($short['change_raw'])->not->toBe($year['change_raw'])
        ->and($short['min_raw'])->not->toBe($year['min_raw']);

    $this->actingAs($user)
        ->getJson('/api/cabinet/prices?period=month&marketplace=ozon')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('state.marketplace', 'ozon');
});

test('the prices insights API returns current summary cards and channel donut data', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();

    $this->actingAs($user)
        ->getJson('/api/cabinet/prices/insights?period=month')
        ->assertOk()
        ->assertJsonCount(4, 'data.cards')
        ->assertJsonPath('data.cards.0.key', 'average')
        ->assertJsonPath('data.cards.0.value', Format::currency(750))
        ->assertJsonPath('data.cards.1.key', 'min')
        ->assertJsonPath('data.cards.1.value', Format::currency(500))
        ->assertJsonPath('data.cards.2.key', 'max')
        ->assertJsonPath('data.cards.2.value', Format::currency(1000))
        ->assertJsonPath('data.cards.3.key', 'channels')
        ->assertJsonPath('data.cards.3.value', Format::number(3))
        ->assertJsonPath('data.donut.title', 'Prices by channel')
        ->assertJsonPath('data.donut.total', Format::number(6).' SKU')
        ->assertJsonCount(3, 'data.donut.segments')
        ->assertJsonPath('data.donut.segments.0.key', 'ozon')
        ->assertJsonPath('data.donut.segments.0.raw', 2)
        ->assertJsonPath('data.details.title', 'Price ranges')
        ->assertJsonCount(4, 'data.details.items')
        ->assertJsonPath('data.details.items.0.key', 'under_1000')
        ->assertJsonPath('data.details.items.0.label', 'Under 1,000');

    $this->actingAs($user)
        ->getJson('/api/cabinet/prices/insights?period=month&marketplace=ozon')
        ->assertOk()
        ->assertJsonPath('data.cards.3.value', Format::number(1))
        ->assertJsonCount(1, 'data.donut.segments')
        ->assertJsonPath('data.donut.total', Format::number(2).' SKU');
});

test('the price history endpoint returns chart points and recent prices', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();

    $response = $this->actingAs($user)
        ->getJson(route('api.cabinet.prices.history', ['listing' => 'ozon:MUG-350']).'?period=month')
        ->assertOk()
        ->assertJsonPath('data.id', 'ozon:MUG-350')
        ->assertJsonPath('data.price', Format::currency(500))
        ->assertJsonPath('meta.period', 'month');

    $history = collect($response->json('data.history'));
    expect($response->json('data.chart.line'))->toStartWith('M')
        ->and($history)->not->toBeEmpty()
        ->and($history->count())->toBeLessThanOrEqual(10)
        ->and($history->first()['price'])->toBeString();

    $this->actingAs($user)
        ->getJson(route('api.cabinet.prices.history', ['listing' => 'unknown']).'?period=month')
        ->assertNotFound();
});

test('the prices API validates its local filters and pagination', function (array $query, string $field) {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();

    $this->actingAs($user)
        ->getJson('/api/cabinet/prices?'.http_build_query($query))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'unknown sort' => [['sort' => 'cost'], 'sort'],
    'unknown direction' => [['dir' => 'sideways'], 'dir'],
    'invalid page' => [['page' => 0], 'page'],
    'invalid per page' => [['per_page' => 15], 'per_page'],
    'oversized search' => [['search' => str_repeat('a', 101)], 'search'],
    'unknown marketplace' => [['marketplace' => 'amazon'], 'marketplace'],
    'unknown period' => [['period' => 'decade'], 'period'],
]);

test('the prices API localizes its labels', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();

    $rows = $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->getJson('/api/cabinet/prices?period=month&marketplace=yandex_market')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    expect($rows->json('data.0.marketplace.label'))->toBe('Яндекс Маркет');

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->getJson('/api/cabinet/prices/insights?period=month')
        ->assertOk()
        ->assertJsonPath('data.cards.0.label', 'Средняя цена')
        ->assertJsonPath('data.cards.3.label', 'Каналы')
        ->assertJsonPath('data.donut.title', 'Цены по каналам');
});
