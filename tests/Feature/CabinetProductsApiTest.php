<?php

use App\Models\User;
use App\Support\Format;
use Carbon\CarbonImmutable;

function seedProductsCabinet(): User
{
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Catalog Store']);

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

test('guests cannot access the products APIs', function () {
    $this->getJson('/api/cabinet/products')->assertUnauthorized();
    $this->getJson('/api/cabinet/products/insights')->assertUnauthorized();
});

test('the products API returns scoped catalog rows with pagination metadata', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedProductsCabinet();
    $otherUser = User::factory()->create();
    createCabinetOrder($otherUser, [
        'marketplace' => 'ozon',
        'ordered_at' => CarbonImmutable::parse('2026-06-10 10:00:00', 'UTC'),
    ], [
        ['product_name' => 'Other Product', 'sku' => 'HDY-001', 'quantity' => 1, 'price' => 100],
    ]);

    $response = $this->actingAs($user)
        ->getJson('/api/cabinet/products?period=month')
        ->assertOk()
        ->assertJsonCount(6, 'data')
        ->assertJsonPath('meta.total', 6)
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('meta.last_page', 1)
        ->assertJsonPath('meta.per_page', 10)
        ->assertJsonPath('meta.from', 1)
        ->assertJsonPath('meta.to', 6)
        ->assertJsonPath('meta.has_previous', false)
        ->assertJsonPath('meta.has_next', false)
        ->assertJsonPath('state.sort', 'name')
        ->assertJsonPath('state.dir', 'asc')
        ->assertJsonPath('state.filters.status', null);

    $rows = collect($response->json('data'));
    $mug = $rows->first(fn (array $row): bool => $row['sku'] === 'MUG-350' && $row['marketplace']['key'] === 'ozon');

    expect($rows->pluck('name'))->not->toContain('Other Product')
        ->and($rows->pluck('sku'))->not->toContain('HDY-001')
        ->and($mug)->not->toBeNull()
        ->and($mug['name'])->toBe('Nordic Mug')
        ->and($mug['price'])->toBe(Format::currency(500))
        ->and($mug['margin_low'])->toBeBool()
        ->and($mug['stock'])->toContain('pcs')
        ->and($mug['status']['key'])->toBeIn(['active', 'out_of_stock'])
        ->and($mug['sales']['revenue'])->toBe(Format::currency(1000))
        ->and($mug['sales']['units'])->toBe(Format::number(2))
        ->and($mug['marketplace']['label'])->toBe('Ozon');
});

test('the products API supports marketplace, status, search, sorting and pagination', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedProductsCabinet();

    $this->actingAs($user)
        ->getJson('/api/cabinet/products?period=month&marketplace=ozon')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('state.marketplace', 'ozon');

    $search = $this->actingAs($user)
        ->getJson('/api/cabinet/products?period=month&search=studio')
        ->assertOk()
        ->assertJsonCount(3, 'data');

    expect(collect($search->json('data'))->every(
        fn (array $row): bool => str_contains($row['name'], 'Studio Headphones'),
    ))->toBeTrue();

    $outOfStock = $this->actingAs($user)
        ->getJson('/api/cabinet/products?period=month&status=out_of_stock')
        ->assertOk();

    expect($outOfStock->json('meta.total'))->toBeGreaterThanOrEqual(4);
    expect(collect($outOfStock->json('data'))->every(
        fn (array $row): bool => $row['status']['key'] === 'out_of_stock',
    ))->toBeTrue();

    $sorted = $this->actingAs($user)
        ->getJson('/api/cabinet/products?period=month&sort=price&dir=desc')
        ->assertOk()
        ->assertJsonCount(6, 'data');

    expect($sorted->json('data.0.sku'))->toBe('AUD-PRO')
        ->and($sorted->json('data.0.price'))->toBe(Format::currency(1000));

    $this->actingAs($user)
        ->getJson('/api/cabinet/products?period=month&per_page=10&page=99')
        ->assertOk()
        ->assertJsonCount(6, 'data')
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('meta.last_page', 1)
        ->assertJsonPath('meta.per_page', 10)
        ->assertJsonPath('meta.total', 6)
        ->assertJsonPath('meta.from', 1)
        ->assertJsonPath('meta.to', 6)
        ->assertJsonPath('state.page', 1);
});

test('the products insights API returns summary cards and channel donut data', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedProductsCabinet();

    $all = $this->actingAs($user)
        ->getJson('/api/cabinet/products/insights?period=month')
        ->assertOk()
        ->assertJsonCount(6, 'data.cards')
        ->assertJsonPath('data.cards.0.key', 'sku')
        ->assertJsonPath('data.cards.0.value', Format::number(6))
        ->assertJsonPath('data.cards.5.key', 'with_sales')
        ->assertJsonPath('data.cards.5.value', Format::number(2))
        ->assertJsonPath('data.donut.title', 'Products by channel')
        ->assertJsonPath('data.donut.total', Format::number(6).' SKU')
        ->assertJsonCount(3, 'data.donut.segments')
        ->assertJsonPath('data.donut.segments.0.key', 'ozon')
        ->assertJsonPath('data.details.title', 'Top products by revenue')
        ->assertJsonCount(2, 'data.details.items');

    expect($all->json('data.donut.segments.0.raw'))->toBe(2)
        ->and($all->json('data.donut.segments.0.percent_formatted'))->toBe(Format::percent(33.3));

    $ozon = $this->actingAs($user)
        ->getJson('/api/cabinet/products/insights?period=month&marketplace=ozon')
        ->assertOk()
        ->assertJsonCount(4, 'data.cards')
        ->assertJsonPath('data.cards.0.value', Format::number(2))
        ->assertJsonPath('data.cards.3.key', 'with_sales')
        ->assertJsonPath('data.cards.3.value', Format::number(1))
        ->assertJsonCount(1, 'data.donut.segments')
        ->assertJsonPath('data.donut.total', Format::number(2).' SKU')
        ->assertJsonCount(1, 'data.details.items');

    expect($ozon->json('data.donut.segments.0.key'))->toBe('ozon');
});

test('the products API validates its local filters and pagination', function (array $query, string $field) {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedProductsCabinet();

    $this->actingAs($user)
        ->getJson('/api/cabinet/products?'.http_build_query($query))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'unknown status' => [['status' => 'archived'], 'status'],
    'unknown sort' => [['sort' => 'brand'], 'sort'],
    'unknown direction' => [['dir' => 'sideways'], 'dir'],
    'invalid page' => [['page' => 0], 'page'],
    'invalid per page' => [['per_page' => 15], 'per_page'],
    'oversized search' => [['search' => str_repeat('a', 101)], 'search'],
    'unknown marketplace' => [['marketplace' => 'amazon'], 'marketplace'],
]);

test('the products API localizes its labels', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedProductsCabinet();

    $rows = $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->getJson('/api/cabinet/products?period=month&marketplace=yandex_market')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    expect($rows->json('data.0.marketplace.label'))->toBe('Яндекс Маркет')
        ->and($rows->json('data.0.status.label'))->toBeIn(['Активен', 'Нет в наличии']);

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->getJson('/api/cabinet/products/insights?period=month&marketplace=yandex_market')
        ->assertOk()
        ->assertJsonPath('data.cards.1.label', 'Без фото')
        ->assertJsonPath('data.cards.2.label', 'Яндекс Маркет')
        ->assertJsonPath('data.cards.3.label', 'С продажами')
        ->assertJsonPath('data.donut.title', 'Товары по каналам');
});
