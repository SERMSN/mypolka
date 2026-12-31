<?php

use App\Models\AdCampaign;
use App\Models\AdCampaignStat;
use App\Models\User;
use App\Support\Format;
use Carbon\CarbonImmutable;

test('guests cannot access the overview API', function () {
    $this->getJson('/api/cabinet/overview')->assertUnauthorized();
});

test('the overview API returns filtered metrics, chart series and overview widgets for the current seller', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Overview Store']);

    createCabinetOrder($user, [
        'order_number' => 'JUNE-OZON',
        'marketplace' => 'ozon',
        'status' => 'delivered',
        'total' => 1000,
        'items_count' => 2,
        'ordered_at' => CarbonImmutable::parse('2026-06-10 10:00:00', 'UTC'),
    ], [
        ['product_name' => 'Nordic Mug', 'sku' => 'MUG-350', 'quantity' => 2, 'price' => 500],
    ]);
    createCabinetOrder($user, [
        'order_number' => 'JUNE-WB',
        'marketplace' => 'wildberries',
        'status' => 'delivered',
        'total' => 2000,
        'items_count' => 4,
        'ordered_at' => CarbonImmutable::parse('2026-06-11 10:00:00', 'UTC'),
    ], [
        ['product_name' => 'Studio Headphones', 'sku' => 'AUD-PRO', 'quantity' => 4, 'price' => 500],
    ]);
    createCabinetOrder($user, [
        'order_number' => 'JUNE-CANCELLED',
        'marketplace' => 'ozon',
        'status' => 'cancelled',
        'total' => 999,
        'items_count' => 1,
        'ordered_at' => CarbonImmutable::parse('2026-06-12 10:00:00', 'UTC'),
    ]);
    createCabinetOrder($user, [
        'order_number' => 'MAY-PREVIOUS',
        'marketplace' => 'ozon',
        'status' => 'delivered',
        'total' => 100,
        'items_count' => 1,
        'ordered_at' => CarbonImmutable::parse('2026-05-20 10:00:00', 'UTC'),
    ]);
    createCabinetOrder($user, [
        'order_number' => 'MAY-TOO-OLD',
        'marketplace' => 'ozon',
        'status' => 'delivered',
        'total' => 300,
        'items_count' => 1,
        'ordered_at' => CarbonImmutable::parse('2026-05-16 10:00:00', 'UTC'),
    ]);
    createCabinetOrder($user, [
        'order_number' => 'JUNE-FUTURE',
        'marketplace' => 'ozon',
        'status' => 'delivered',
        'total' => 777,
        'items_count' => 1,
        'ordered_at' => CarbonImmutable::parse('2026-06-16 10:00:00', 'UTC'),
    ]);

    $otherUser = User::factory()->create();
    createCabinetOrder($otherUser, [
        'order_number' => 'OTHER-SELLER',
        'marketplace' => 'ozon',
        'status' => 'delivered',
        'total' => 999999,
        'items_count' => 1,
        'ordered_at' => CarbonImmutable::parse('2026-06-10 10:00:00', 'UTC'),
    ]);

    $response = $this->actingAs($user)->getJson('/api/cabinet/overview');

    $response->assertOk()
        ->assertJsonPath('data.metrics.revenue.value', Format::currency(3000))
        ->assertJsonPath('data.metrics.revenue.change', Format::percent(2900.0))
        ->assertJsonPath('data.metrics.revenue.direction', 'up')
        ->assertJsonPath('data.metrics.orders.value', Format::number(2))
        ->assertJsonPath('data.metrics.orders.change', Format::percent(100.0))
        ->assertJsonPath('data.metrics.average.value', Format::currency(1500))
        ->assertJsonPath('data.metrics.average.change', Format::percent(1400.0))
        ->assertJsonStructure([
            'data' => [
                'metrics' => [
                    'net_profit' => ['value', 'raw', 'change', 'direction', 'meta'],
                ],
            ],
        ])
        ->assertJsonPath('meta.period', 'month')
        ->assertJsonPath('meta.period_label', '1 month')
        ->assertJsonPath('meta.marketplace', null)
        ->assertJsonPath('meta.from', '2026-06-01')
        ->assertJsonPath('meta.to', '2026-06-15')
        ->assertJsonPath('meta.previous_from', '2026-05-17')
        ->assertJsonPath('meta.previous_to', '2026-05-31')
        ->assertJsonPath('state.period', 'month')
        ->assertJsonPath('state.marketplace', null);

    expect($response->json('data.metrics.net_profit.raw'))->toBeNumeric()
        ->and($response->json('data.metrics.net_profit.raw'))->toBeGreaterThan(0.0)
        ->and($response->json('data.metrics.net_profit.change'))->not->toBeNull();

    expect(collect($response->json('data.revenue_chart.categories'))->count())->toBe(15)
        ->and($response->json('data.revenue_chart.labels.revenue'))->toBe('Revenue')
        ->and($response->json('data.revenue_chart.labels.profit'))->toBe('Net profit')
        ->and($response->json('data.revenue_chart.labels.previous'))->toBe('Previous period')
        ->and($response->json('data.revenue_chart.has_data'))->toBeTrue()
        ->and(collect($response->json('data.revenue_chart.current.revenue'))->sum())->toEqual(3000)
        ->and($response->json('data.revenue_chart.current.revenue.9'))->toEqual(1000)
        ->and($response->json('data.revenue_chart.current.revenue.10'))->toEqual(2000)
        ->and(collect($response->json('data.revenue_chart.current.profit'))->count())->toBe(15)
        ->and(collect($response->json('data.revenue_chart.previous.revenue'))->sum())->toEqual(100);

    expect($response->json('data.attention.total'))->toBeGreaterThanOrEqual(4)
        ->and(collect($response->json('data.attention.items')))->toHaveCount(3)
        ->and(str_contains($response->json('data.attention.items.0.action_url'), '/stocks'))->toBeTrue();

    expect($response->json('data.channels.total_raw'))->toEqual(3000)
        ->and(collect($response->json('data.channels.segments')))->toHaveCount(2)
        ->and($response->json('data.channels.segments.0.key'))->toBe('wildberries')
        ->and($response->json('data.channels.segments.0.revenue_raw'))->toEqual(2000)
        ->and($response->json('data.channels.segments.0.percent_formatted'))->toBe(Format::percent(66.7))
        ->and($response->json('data.channels.segments.1.key'))->toBe('ozon');

    expect($response->json('data.ads.spend_raw'))->toEqual(222.0)
        ->and($response->json('data.ads.drr_raw'))->toEqual(7.4)
        ->and($response->json('data.ads.threshold'))->toEqual(25)
        ->and($response->json('data.ads.tone'))->toBe('green')
        ->and($response->json('data.ads.gauge_percent'))->toBe(29.6)
        ->and($response->json('data.stocks.available_raw'))->toBeInt()
        ->and($response->json('data.stocks.deficit_raw'))->toBeInt()
        ->and($response->json('data.stocks.average_days_raw'))->toBeNumeric();

    expect($response->json('data.abc.a.count'))->toBe(Format::number(1))
        ->and($response->json('data.abc.b.count'))->toBe(Format::number(0))
        ->and($response->json('data.abc.c.count'))->toBe(Format::number(1))
        ->and($response->json('data.abc.total'))->toBe(Format::currency(3000))
        ->and($response->json('data.abc.top.0.name'))->toBe('Studio Headphones');

    expect($response->json('data.change_feed'))->toHaveCount(4)
        ->and($response->json('data.change_feed.0.title'))->toBe('Revenue')
        ->and($response->json('data.change_feed.0.delta'))->toBe(Format::percent(2900.0, 1, true));

    expect($response->json('data.top_products'))->toHaveCount(2)
        ->and($response->json('data.top_products.0.name'))->toBe('Studio Headphones')
        ->and($response->json('data.top_products.0.marketplace.short_label'))->toBe('WB')
        ->and($response->json('data.top_products.0.revenue'))->toBe(Format::currency(2000))
        ->and($response->json('data.top_products.0.units'))->toBe(Format::number(4))
        ->and($response->json('data.top_products.1.name'))->toBe('Nordic Mug');

    expect($response->json('data.revenue_structure.total_raw'))->toEqual(3000)
        ->and(collect($response->json('data.revenue_structure.segments')))->toHaveCount(2)
        ->and($response->json('data.revenue_structure.segments.0.label'))->toBe('Electronics')
        ->and($response->json('data.revenue_structure.segments.0.value_raw'))->toEqual(2000)
        ->and($response->json('data.revenue_structure.segments.1.label'))->toBe('Home');

    expect($response->json('data.stores.accounts_count'))->toBe(5)
        ->and(collect($response->json('data.stores.rows')))->toHaveCount(5)
        ->and($response->json('data.stores.rows.0.revenue_raw'))->toEqual(1100);
});

test('the overview API applies the marketplace filter to every widget', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Filter Store']);

    createCabinetOrder($user, [
        'order_number' => 'OZON-1',
        'marketplace' => 'ozon',
        'total' => 1000,
        'items_count' => 2,
        'ordered_at' => CarbonImmutable::parse('2026-06-10 10:00:00', 'UTC'),
    ], [
        ['product_name' => 'Nordic Mug', 'sku' => 'MUG-350', 'quantity' => 2, 'price' => 500],
    ]);
    createCabinetOrder($user, [
        'order_number' => 'WB-1',
        'marketplace' => 'wildberries',
        'total' => 5000,
        'items_count' => 1,
        'ordered_at' => CarbonImmutable::parse('2026-06-11 10:00:00', 'UTC'),
    ], [
        ['product_name' => 'Studio Headphones', 'sku' => 'AUD-PRO', 'quantity' => 1, 'price' => 5000],
    ]);

    $response = $this->actingAs($user)
        ->getJson('/api/cabinet/overview?'.http_build_query([
            'marketplace' => 'ozon',
            'period' => 'month',
        ]));

    $response->assertOk()
        ->assertJsonPath('data.metrics.revenue.value', Format::currency(1000))
        ->assertJsonPath('data.metrics.orders.value', Format::number(1))
        ->assertJsonPath('meta.marketplace', 'ozon')
        ->assertJsonPath('meta.marketplace_label', 'Ozon')
        ->assertJsonPath('state.marketplace', 'ozon')
        ->assertJsonPath('data.channels.total_raw', 1000)
        ->assertJsonPath('data.channels.segments.0.key', 'ozon')
        ->assertJsonCount(1, 'data.channels.segments')
        ->assertJsonCount(1, 'data.top_products')
        ->assertJsonPath('data.top_products.0.marketplace.key', 'ozon')
        ->assertJsonCount(1, 'data.revenue_structure.segments')
        ->assertJsonPath('data.revenue_structure.segments.0.label', 'Home')
        ->assertJsonPath('data.stores.accounts_count', 2)
        ->assertJsonCount(2, 'data.stores.rows');

    expect(collect($response->json('data.stores.rows'))->sum('revenue_raw'))->toEqual(1000);
    expect(collect($response->json('data.revenue_chart.current.revenue'))->sum())->toEqual(1000);
});

test('the overview API resolves rolling and calendar periods', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = User::factory()->create();

    $orders = [
        ['2026-06-15 10:00:00', 100],
        ['2026-06-09 10:00:00', 200],
        ['2026-06-08 10:00:00', 300],
        ['2026-04-20 10:00:00', 400],
        ['2026-03-19 10:00:00', 500],
        ['2026-03-17 10:00:00', 600],
        ['2026-01-10 10:00:00', 700],
        ['2025-12-31 10:00:00', 800],
    ];

    foreach ($orders as [$date, $total]) {
        createCabinetOrder($user, [
            'total' => $total,
            'ordered_at' => CarbonImmutable::parse($date, 'UTC'),
        ]);
    }

    $revenue = function (string $period) use ($user): array {
        $response = $this->actingAs($user)
            ->getJson('/api/cabinet/overview?'.http_build_query(['period' => $period]))
            ->assertOk();

        return [
            'revenue' => $response->json('data.metrics.revenue.value'),
            'categories' => collect($response->json('data.revenue_chart.categories'))->count(),
            'state' => $response->json('state.period'),
        ];
    };

    expect($revenue('1d'))->toMatchArray([
        'revenue' => Format::currency(100),
        'categories' => 24,
        'state' => '1d',
    ]);
    expect($revenue('7d'))->toMatchArray([
        'revenue' => Format::currency(300),
        'categories' => 7,
        'state' => '7d',
    ]);
    expect($revenue('month'))->toMatchArray([
        'revenue' => Format::currency(600),
        'categories' => 15,
        'state' => 'month',
    ]);
    expect($revenue('quarter'))->toMatchArray([
        'revenue' => Format::currency(1000),
        'categories' => 76,
        'state' => 'quarter',
    ]);
    expect($revenue('90d'))->toMatchArray([
        'revenue' => Format::currency(1500),
        'categories' => 90,
        'state' => '90d',
    ]);
    expect($revenue('year'))->toMatchArray([
        'revenue' => Format::currency(2800),
        'categories' => 166,
        'state' => 'year',
    ]);
});

test('the overview chart is hourly for the one-day period', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Hourly Store']);

    foreach ([
        ['H-10-A', '2026-06-15 10:15:00', 1000],
        ['H-10-B', '2026-06-15 10:45:00', 2000],
        ['H-14', '2026-06-15 14:05:00', 3000],
        ['H-PREV', '2026-06-14 11:00:00', 500],
    ] as [$number, $date, $total]) {
        createCabinetOrder($user, [
            'order_number' => $number,
            'marketplace' => 'ozon',
            'status' => 'delivered',
            'total' => $total,
            'items_count' => 1,
            'ordered_at' => CarbonImmutable::parse($date, 'UTC'),
        ]);
    }

    $response = $this->actingAs($user)
        ->getJson('/api/cabinet/overview?period=1d')
        ->assertOk()
        ->assertJsonPath('meta.period', '1d')
        ->assertJsonPath('meta.period_label', '1 day')
        ->assertJsonPath('meta.from', '2026-06-15')
        ->assertJsonPath('meta.to', '2026-06-15')
        ->assertJsonPath('meta.previous_from', '2026-06-14')
        ->assertJsonPath('meta.previous_to', '2026-06-14')
        ->assertJsonPath('meta.granularity', 'hour')
        ->assertJsonPath('data.revenue_chart.granularity', 'hour')
        ->assertJsonPath('data.revenue_chart.categories.0', '00:00')
        ->assertJsonPath('data.revenue_chart.categories.23', '23:00');

    expect(collect($response->json('data.revenue_chart.categories'))->count())->toBe(24)
        ->and($response->json('data.revenue_chart.current.revenue.10'))->toEqual(3000)
        ->and($response->json('data.revenue_chart.current.revenue.14'))->toEqual(3000)
        ->and(collect($response->json('data.revenue_chart.current.revenue'))->sum())->toEqual(6000)
        ->and($response->json('data.revenue_chart.previous.revenue.11'))->toEqual(500)
        ->and(collect($response->json('data.revenue_chart.previous.revenue'))->sum())->toEqual(500)
        ->and($response->json('data.revenue_chart.has_data'))->toBeTrue();
});

test('hourly profit includes actual advertising spend', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = User::factory()->create();
    $store = $user->stores()->create([
        'store_name' => 'Hourly Ads Store',
        'marketplace' => 'ozon',
        'data_source' => 'ozon',
    ]);
    $campaign = AdCampaign::query()->create([
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'external_campaign_id' => 'hourly-campaign',
        'name' => 'Hourly campaign',
        'type' => 'search',
        'status' => 'active',
        'currency' => 'RUB',
        'daily_budget' => 1000,
    ]);
    AdCampaignStat::query()->create([
        'seller_id' => $store->id,
        'campaign_id' => $campaign->id,
        'marketplace' => 'ozon',
        'date' => '2026-06-15',
        'impressions' => 1000,
        'clicks' => 10,
        'spend' => 1000,
        'orders' => 1,
        'revenue' => 2000,
        'ctr' => 1,
        'cpc' => 100,
        'drr' => 50,
    ]);

    foreach ([['H-10', '2026-06-15 10:00:00', 1000], ['H-12', '2026-06-15 12:00:00', 1000]] as [$number, $date, $total]) {
        createCabinetOrder($user, [
            'order_number' => $number,
            'marketplace' => 'ozon',
            'status' => 'delivered',
            'total' => $total,
            'items_count' => 1,
            'ordered_at' => CarbonImmutable::parse($date, 'UTC'),
        ]);
    }

    $response = $this->actingAs($user)
        ->getJson('/api/cabinet/overview?period=1d')
        ->assertOk()
        ->assertJsonPath('meta.granularity', 'hour');

    $profit = $response->json('data.revenue_chart.current.profit');

    expect(collect($profit)->sum())->toEqual($response->json('data.metrics.net_profit.raw'))
        ->and($profit[10])->toEqual(200)
        ->and($profit[12])->toEqual(200);
});

test('the overview API rejects values outside the filter whitelists', function (array $query, string $field) {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Validation Store']);

    $this->actingAs($user)
        ->getJson('/api/cabinet/overview?'.http_build_query($query))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'unknown period' => [['period' => '30d'], 'period'],
    'unknown marketplace' => [['marketplace' => 'amazon'], 'marketplace'],
    'unknown section' => [['section' => 'legacy'], 'section'],
]);

test('the overview API localizes its labels', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 14:30:00', 'UTC'));

    $user = User::factory()->create();
    $user->stores()->create(['store_name' => 'Overview Store', 'marketplace' => 'yandex_market']);
    createCabinetOrder($user, [
        'marketplace' => 'yandex_market',
        'ordered_at' => CarbonImmutable::parse('2026-06-10 10:00:00', 'UTC'),
    ], [
        ['product_name' => 'Nordic Mug', 'sku' => 'MUG-350', 'quantity' => 1, 'price' => 100],
    ]);

    $this->actingAs($user)
        ->withSession(['locale' => 'ru'])
        ->getJson('/api/cabinet/overview')
        ->assertOk()
        ->assertJsonPath('meta.period_label', '1 месяц')
        ->assertJsonPath('data.revenue_chart.labels.revenue', 'Выручка')
        ->assertJsonPath('data.revenue_chart.labels.profit', 'Чистая прибыль')
        ->assertJsonPath('data.revenue_chart.labels.previous', 'Прошлый период')
        ->assertJsonPath('data.channels.segments.0.label', 'Яндекс Маркет')
        ->assertJsonPath('data.top_products.0.marketplace.label', 'Яндекс Маркет');
});
