<?php

use App\Models\Product;
use App\Models\ProductStockSnapshot;
use App\Models\Seller;
use App\Models\User;
use Carbon\CarbonImmutable;

function stockHistoryStore(User $user): Seller
{
    return $user->stores()->create([
        'store_name' => 'Stock History Store',
        'marketplace' => 'ozon',
        'data_source' => 'ozon',
        'client_id' => '1000001',
        'api_key' => 'mock-ozon-api-key',
        'connection_status' => 'connected',
    ]);
}

test('the stock history endpoint returns Ozon warehouse snapshots', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 14:30:00', 'UTC'));
    $user = User::factory()->create();
    $store = stockHistoryStore($user);
    $product = Product::query()->create([
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'external_product_id' => '500001',
        'offer_id' => 'MUG-350',
        'sku' => '500001',
        'name' => 'Nordic Mug',
        'price' => 800,
        'stock_available' => 5,
        'status' => 'active',
        'is_present' => true,
    ]);

    foreach ([
        ['2026-12-01', 10, false],
        ['2026-12-10', 8, false],
        ['2026-12-15', 5, true],
    ] as [$date, $available, $current]) {
        ProductStockSnapshot::query()->create([
            'product_id' => $product->id,
            'seller_id' => $store->id,
            'marketplace' => 'ozon',
            'external_product_id' => '500001',
            'sku' => '500001',
            'offer_id' => 'MUG-350',
            'warehouse_id' => '201',
            'warehouse_name' => 'FBS warehouse',
            'scheme' => 'fbs',
            'snapshot_date' => $date,
            'present' => $available,
            'reserved' => 0,
            'available' => $available,
            'in_transit' => 2,
            'is_current' => $current,
        ]);
    }

    $rows = collect($this->actingAs($user)
        ->getJson('/api/cabinet/stocks?period=month&per_page=500')
        ->assertOk()
        ->json('data'));

    expect($rows)->toHaveCount(1)
        ->and($rows->first()['listing_id'])->toBe('ozon:500001')
        ->and($rows->first()['warehouse_id'])->toBe('201')
        ->and($rows->first()['scheme'])->toBe('fbs');

    $response = $this->actingAs($user)
        ->getJson(route('api.cabinet.stocks.history', ['listing' => 'ozon:500001']).'?warehouse=201&scheme=fbs&period=month')
        ->assertOk()
        ->assertJsonPath('data.available_raw', 5)
        ->assertJsonPath('data.in_transit_raw', 2)
        ->assertJsonPath('data.min_available_raw', 5)
        ->assertJsonPath('data.max_available_raw', 10)
        ->assertJsonPath('data.warehouse.name', 'FBS warehouse')
        ->assertJsonPath('data.scheme', 'FBS');

    expect($response->json('data.history'))->toHaveCount(3)
        ->and($response->json('data.history.0.date'))->not->toBeEmpty()
        ->and($response->json('data.history.0.available_raw'))->toBe(5)
        ->and($response->json('data.chart.line'))->not->toBeEmpty();
});

test('the stock history endpoint returns not found for an unknown listing', function () {
    $user = User::factory()->create();
    stockHistoryStore($user);

    $this->actingAs($user)
        ->getJson(route('api.cabinet.stocks.history', ['listing' => 'ozon:missing']).'?warehouse=201&scheme=fbs&period=month')
        ->assertNotFound();
});

test('demo stock history is generated deterministically', function () {
    $user = seedMarketingCabinet();

    $row = collect($this->actingAs($user)
        ->getJson('/api/cabinet/stocks?period=month&per_page=500')
        ->assertOk()
        ->json('data'))->first();

    expect($row)->not->toBeNull();

    $this->actingAs($user)
        ->getJson(route('api.cabinet.stocks.history', ['listing' => $row['listing_id']]).'?warehouse='.$row['warehouse']['id'].'&scheme='.$row['scheme'].'&period=month')
        ->assertOk()
        ->assertJsonPath('data.name', $row['name']);
});
