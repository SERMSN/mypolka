<?php

use App\Models\User;
use App\Support\Format;
use Carbon\CarbonImmutable;

function seedStocksCabinet(): User
{
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Stock Store']);

    createCabinetOrder($user, [
        'marketplace' => 'ozon',
        'total' => 1000,
        'items_count' => 2,
        'ordered_at' => CarbonImmutable::parse('2026-06-10 10:00:00', 'UTC'),
    ], [
        ['product_name' => 'Nordic Mug', 'sku' => 'MUG-350', 'quantity' => 2, 'price' => 500],
    ]);
    createCabinetOrder($user, [
        'marketplace' => 'wildberries',
        'total' => 2000,
        'items_count' => 2,
        'ordered_at' => CarbonImmutable::parse('2026-06-11 10:00:00', 'UTC'),
    ], [
        ['product_name' => 'Studio Headphones', 'sku' => 'AUD-PRO', 'quantity' => 2, 'price' => 1000],
    ]);

    return $user;
}

test('guests cannot access the stocks APIs', function () {
    $this->getJson('/api/cabinet/stocks')->assertUnauthorized();
    $this->getJson('/api/cabinet/stocks/insights')->assertUnauthorized();
});

test('the stocks API returns warehouse rows with stock metrics and pagination metadata', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedStocksCabinet();
    $otherUser = User::factory()->create();
    createCabinetOrder($otherUser, [
        'marketplace' => 'ozon',
        'ordered_at' => CarbonImmutable::parse('2026-06-10 10:00:00', 'UTC'),
    ], [
        ['product_name' => 'Other Product', 'sku' => 'HDY-001', 'quantity' => 1, 'price' => 100],
    ]);

    $response = $this->actingAs($user)
        ->getJson('/api/cabinet/stocks?period=month')
        ->assertOk()
        ->assertJsonCount(6, 'data')
        ->assertJsonPath('meta.total', 6)
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('meta.last_page', 1)
        ->assertJsonPath('state.sort', 'days_of_stock')
        ->assertJsonPath('state.dir', 'asc')
        ->assertJsonPath('state.filters.warehouse', null);

    $rows = collect($response->json('data'));
    $row = $rows->first(fn (array $item): bool => $item['sku'] === 'MUG-350' && $item['marketplace']['key'] === 'ozon');

    expect($rows->pluck('sku'))->not->toContain('HDY-001')
        ->and($row)->not->toBeNull()
        ->and($row['store'])->toContain('Stock Store')
        ->and($row['warehouse']['id'])->toBe('ozon')
        ->and($row['warehouse']['name'])->toBe('Ozon · Khorugvino')
        ->and($row['available'])->toContain('pcs')
        ->and($row['avg_daily_sales'])->toBe(Format::number(2 / 15, 1))
        ->and($row['in_transit'])->toContain('pcs')
        ->and($row['days_badge_class'])->toBeString();

    $days = $rows->pluck('days_of_stock_raw')->filter(fn ($value): bool => $value !== null)->values()->all();
    $expectedDays = $days;
    sort($expectedDays);

    expect($days)->toEqual($expectedDays);

    foreach ($rows as $item) {
        $rawDays = $item['days_of_stock_raw'];
        $expectedTone = $rawDays === null
            ? 'bg-gray-100'
            : ($rawDays < 7 ? 'bg-red-50' : ($rawDays < 14 ? 'bg-amber-50' : 'bg-green-50'));

        expect($item['days_badge_class'])->toContain($expectedTone);
    }
});

test('the stocks API supports warehouse, search, sorting and pagination', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedStocksCabinet();

    $ozon = $this->actingAs($user)
        ->getJson('/api/cabinet/stocks?period=month&warehouse=ozon')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('state.filters.warehouse', 'ozon');

    expect(collect($ozon->json('data'))->every(
        fn (array $row): bool => $row['warehouse']['id'] === 'ozon',
    ))->toBeTrue();

    $search = $this->actingAs($user)
        ->getJson('/api/cabinet/stocks?period=month&search=studio')
        ->assertOk()
        ->assertJsonCount(3, 'data');

    expect(collect($search->json('data'))->every(
        fn (array $row): bool => str_contains($row['name'], 'Studio Headphones'),
    ))->toBeTrue();

    $this->actingAs($user)
        ->getJson('/api/cabinet/stocks?period=month&per_page=10&page=99')
        ->assertOk()
        ->assertJsonCount(6, 'data')
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('meta.last_page', 1)
        ->assertJsonPath('meta.total', 6)
        ->assertJsonPath('meta.from', 1)
        ->assertJsonPath('meta.to', 6)
        ->assertJsonPath('state.page', 1);
});

test('the stocks insights API matches the table stock summary', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedStocksCabinet();

    $table = $this->actingAs($user)
        ->getJson('/api/cabinet/stocks?period=month&per_page=500')
        ->assertOk();
    $rows = collect($table->json('data'));
    $available = (int) $rows->sum('available_raw');
    $transit = (int) $rows->sum('in_transit_raw');
    $deficit = $rows->filter(fn (array $row): bool => $row['days_of_stock_raw'] !== null && $row['days_of_stock_raw'] < 7)->count();
    $days = $rows->pluck('days_of_stock_raw')->filter(fn ($value): bool => $value !== null)->values();
    $averageDays = $days->count() > 0 ? $days->avg() : 0.0;

    $response = $this->actingAs($user)
        ->getJson('/api/cabinet/stocks/insights?period=month')
        ->assertOk()
        ->assertJsonCount(4, 'data.cards')
        ->assertJsonPath('data.cards.0.key', 'available')
        ->assertJsonPath('data.cards.0.value', Format::number($available).' pcs')
        ->assertJsonPath('data.cards.1.key', 'in_transit')
        ->assertJsonPath('data.cards.1.value', Format::number($transit).' pcs')
        ->assertJsonPath('data.cards.2.key', 'deficit')
        ->assertJsonPath('data.cards.2.value', Format::number($deficit))
        ->assertJsonPath('data.cards.3.key', 'average_days')
        ->assertJsonPath('data.cards.3.value', Format::number($averageDays).' days')
        ->assertJsonPath('data.donut.title', 'Stock by channel')
        ->assertJsonPath('data.donut.total', Format::number($available).' pcs')
        ->assertJsonPath('data.details.title', 'Stock by warehouse')
        ->assertJsonPath('data.details.total', Format::number($available).' pcs');

    expect($response->json('data.donut.segments'))->toBeArray()
        ->and($response->json('data.details.items'))->not->toBeEmpty();
});

test('the stocks API validates its local filters and pagination', function (array $query, string $field) {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedStocksCabinet();

    $this->actingAs($user)
        ->getJson('/api/cabinet/stocks?'.http_build_query($query))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'unknown warehouse' => [['warehouse' => 'unknown'], 'warehouse'],
    'unknown sort' => [['sort' => 'warehouse'], 'sort'],
    'unknown direction' => [['dir' => 'sideways'], 'dir'],
    'invalid page' => [['page' => 0], 'page'],
    'invalid per page' => [['per_page' => 15], 'per_page'],
    'oversized search' => [['search' => str_repeat('a', 101)], 'search'],
    'unknown marketplace' => [['marketplace' => 'amazon'], 'marketplace'],
]);

test('the stocks API localizes its labels', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedStocksCabinet();

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->getJson('/api/cabinet/stocks?period=month&marketplace=ozon')
        ->assertOk()
        ->assertJsonPath('data.0.warehouse.name', 'Ozon · Хоругвино');

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->getJson('/api/cabinet/stocks/insights?period=month&marketplace=ozon')
        ->assertOk()
        ->assertJsonPath('data.cards.0.label', 'На складах')
        ->assertJsonPath('data.cards.1.label', 'В пути')
        ->assertJsonPath('data.cards.2.label', 'Дефицит')
        ->assertJsonPath('data.cards.3.label', 'Средний запас')
        ->assertJsonPath('data.donut.title', 'Остатки по каналам')
        ->assertJsonPath('data.details.title', 'Остатки по складам');
});
