<?php

use App\Models\User;
use App\Services\Cabinet\CabinetAnalyticsService;
use App\Services\Cabinet\CabinetDataService;
use App\Support\Format;
use Carbon\CarbonImmutable;

test('guests cannot access the unit economics APIs', function () {
    $this->getJson('/api/cabinet/unit-economics')->assertUnauthorized();
    $this->getJson('/api/cabinet/unit-economics/insights')->assertUnauthorized();
    $this->getJson('/api/cabinet/unit-economics/ozon:MUG-350')->assertUnauthorized();
});

test('the unit economics summary returns store-level cards, structure and potential', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();

    $response = $this->actingAs($user)
        ->getJson('/api/cabinet/unit-economics/insights?period=month')
        ->assertOk()
        ->assertJsonCount(5, 'data.cards')
        ->assertJsonPath('data.cards.0.key', 'revenue')
        ->assertJsonPath('data.cards.1.key', 'expenses')
        ->assertJsonPath('data.cards.2.key', 'profit')
        ->assertJsonPath('data.cards.3.key', 'margin')
        ->assertJsonPath('data.cards.4.key', 'drr')
        ->assertJsonPath('data.cards.0.icon', 'bar-chart')
        ->assertJsonPath('data.cards.1.icon', 'receipt')
        ->assertJsonPath('data.cards.2.icon', 'trending-up')
        ->assertJsonPath('data.cards.3.icon', 'percent')
        ->assertJsonPath('data.cards.4.icon', 'percent')
        ->assertJsonCount(7, 'data.structure')
        ->assertJsonPath('data.products', 2)
        ->assertJsonPath('data.units', 4)
        ->assertJsonPath('state.period', 'month');

    expect($response->json('data.cards.0.value'))->toBe(Format::currency(3000))
        ->and($response->json('data.potential'))->not->toBeEmpty()
        ->and($response->json('data.structure.0.key'))->toBe('cost')
        ->and($response->json('data.structure.6.key'))->toBe('profit');
});

test('the unit economics API returns sold products with search, sorting and marketplace scope', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();
    $seller = $user->ensureSeller();
    $other = User::factory()->create();
    createCabinetOrder($other, [
        'marketplace' => 'ozon',
        'ordered_at' => now()->subDays(3),
    ], [
        ['product_name' => 'Other Product', 'sku' => 'OTH-001', 'quantity' => 1, 'price' => 500],
    ]);

    $response = $this->actingAs($user)
        ->getJson('/api/cabinet/unit-economics?period=month&sort=revenue&dir=desc')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('state.sort', 'revenue')
        ->assertJsonPath('state.dir', 'desc');

    expect($response->json('data.0.sku'))->toBe('AUD-PRO')
        ->and(collect($response->json('data'))->pluck('sku'))->not->toContain('OTH-001');

    $mug = collect($response->json('data'))->first(fn (array $row): bool => $row['id'] === 'ozon:MUG-350');
    $catalog = app(CabinetDataService::class)->catalog($seller);
    $analytics = app(CabinetAnalyticsService::class);
    $cost = (float) $catalog['ozon:MUG-350']['cost'] * 2;

    $profit = round(
        1000
            - $cost
            - 1000 * app(CabinetDataService::class)->commissionRate('ozon')
            - app(CabinetDataService::class)->logisticsCost('ozon')
            - 1000 * $analytics->storageRate()
            - 1000 * $analytics->adsRate()
            - 1000 * $analytics->taxRate(),
        2,
    );

    expect($mug)->not->toBeNull()
        ->and($mug['units_raw'])->toBe(2)
        ->and($mug['revenue_raw'])->toEqual(1000.0)
        ->and($mug['profit_raw'])->toEqual($profit)
        ->and($mug['price'])->toBe(Format::currency(500));

    $search = $this->actingAs($user)
        ->getJson('/api/cabinet/unit-economics?period=month&search=headphones')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    expect($search->json('data.0.sku'))->toBe('AUD-PRO');

    $this->actingAs($user)
        ->getJson('/api/cabinet/unit-economics?period=month&marketplace=ozon')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', 'ozon:MUG-350');
});

test('the unit economics detail returns waterfall, structure and scenarios', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();

    $response = $this->actingAs($user)
        ->getJson('/api/cabinet/unit-economics/ozon:MUG-350?period=month')
        ->assertOk()
        ->assertJsonPath('data.name', 'Nordic Mug')
        ->assertJsonPath('data.marketplace.key', 'ozon')
        ->assertJsonPath('data.units_raw', 2)
        ->assertJsonCount(7, 'data.structure')
        ->assertJsonCount(8, 'data.waterfall_period.bars')
        ->assertJsonCount(8, 'data.waterfall_unit.bars')
        ->assertJsonCount(4, 'data.scenarios')
        ->assertJsonPath('data.waterfall_period.bars.0.key', 'revenue')
        ->assertJsonPath('data.waterfall_period.bars.7.key', 'profit');

    expect($response->json('data.scenarios.0.key'))->toBe('base')
        ->and($response->json('data.profit'))->toBe(Format::currency($response->json('data.profit_raw')));

    $this->actingAs($user)
        ->getJson('/api/cabinet/unit-economics/unknown:SKU?period=month')
        ->assertNotFound();
});

test('the unit economics API validates its filters and localizes its labels', function (array $query, string $field) {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();

    $this->actingAs($user)
        ->getJson('/api/cabinet/unit-economics?'.http_build_query($query))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'unknown sort' => [['sort' => 'expenses'], 'sort'],
    'unknown direction' => [['dir' => 'sideways'], 'dir'],
    'invalid page' => [['page' => 0], 'page'],
    'invalid per page' => [['per_page' => 15], 'per_page'],
    'oversized search' => [['search' => str_repeat('a', 101)], 'search'],
    'unknown marketplace' => [['marketplace' => 'amazon'], 'marketplace'],
]);

test('the unit economics API localizes its labels in Russian', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = seedMarketingCabinet();

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->getJson('/api/cabinet/unit-economics/insights?period=month')
        ->assertOk()
        ->assertJsonPath('data.cards.0.label', 'Выручка')
        ->assertJsonPath('data.structure.0.label', 'Себестоимость')
        ->assertJsonPath('data.structure.6.label', 'Прибыль');
});
