<?php

use App\Models\AdCampaign;
use App\Models\AdCampaignStat;
use App\Models\AlertResolution;
use App\Models\MarketplaceReview;
use App\Models\Product;
use App\Models\ProductPriceSnapshot;
use App\Models\ProductStockSnapshot;
use App\Models\Seller;
use App\Models\SyncRun;
use App\Models\User;
use Carbon\CarbonImmutable;

function ozonAlertStore(User $user): Seller
{
    return $user->stores()->create([
        'store_name' => 'Alerts Store',
        'marketplace' => 'ozon',
        'data_source' => 'ozon',
        'client_id' => '1000001',
        'api_key' => 'mock-ozon-api-key',
        'connection_status' => 'connected',
    ]);
}

function ozonAlertRun(Seller $store, string $type, string $status, string $finishedAt, array $overrides = []): SyncRun
{
    $finished = CarbonImmutable::parse($finishedAt, 'UTC');

    return SyncRun::query()->create(array_merge([
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'type' => $type,
        'mode' => 'initial',
        'status' => $status,
        'records' => 1,
        'started_at' => $finished->subMinute(),
        'finished_at' => $finished,
    ], $overrides));
}

test('Ozon alerts are built from real data and actual sync runs', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 14:30:00', 'UTC'));
    $user = User::factory()->create();
    $store = ozonAlertStore($user);
    $product = Product::query()->create([
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'external_product_id' => '500001',
        'offer_id' => 'MUG-350',
        'sku' => '500001',
        'name' => 'Nordic Mug',
        'price' => 800,
        'stock_available' => 0,
        'status' => 'out_of_stock',
        'is_present' => true,
    ]);

    ProductPriceSnapshot::query()->create([
        'product_id' => $product->id,
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'external_product_id' => '500001',
        'sku' => '500001',
        'offer_id' => 'MUG-350',
        'snapshot_date' => '2026-12-01',
        'price' => 1000,
        'old_price' => 1100,
        'min_price' => 900,
        'net_price' => 850,
        'currency' => 'RUB',
    ]);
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
        'snapshot_date' => '2026-12-15',
        'present' => 0,
        'reserved' => 0,
        'available' => 0,
        'in_transit' => 0,
        'is_current' => true,
    ]);
    $campaign = AdCampaign::query()->create([
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'external_campaign_id' => 'campaign-1',
        'name' => 'Search campaign',
        'type' => 'search',
        'status' => 'active',
        'currency' => 'RUB',
        'daily_budget' => 1000,
    ]);
    AdCampaignStat::query()->create([
        'seller_id' => $store->id,
        'campaign_id' => $campaign->id,
        'marketplace' => 'ozon',
        'date' => '2026-12-14',
        'impressions' => 1000,
        'clicks' => 10,
        'spend' => 100,
        'orders' => 1,
        'revenue' => 100,
        'ctr' => 1,
        'cpc' => 10,
        'drr' => 100,
    ]);
    MarketplaceReview::query()->create([
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'external_review_id' => 'RV-1',
        'sku' => '500001',
        'product_name' => 'Nordic Mug',
        'rating' => 5,
        'text' => 'Great mug',
        'status' => 'NEW',
        'answered' => false,
        'published_at' => '2026-12-14 12:00:00',
    ]);

    foreach ([
        ['stocks', '2026-12-15 10:00:00'],
        ['advertising', '2026-12-15 10:05:00'],
        ['reviews', '2026-12-15 10:10:00'],
        ['prices', '2026-12-15 10:15:00'],
    ] as [$type, $finishedAt]) {
        ozonAlertRun($store, $type, SyncRun::STATUS_SUCCESS, $finishedAt);
    }

    $failed = ozonAlertRun($store, 'orders', SyncRun::STATUS_FAILED, '2026-12-15 11:00:00', [
        'mode' => 'incremental',
        'error' => 'Ozon API timeout',
    ]);
    $failed->errors()->create([
        'seller_id' => $store->id,
        'method' => '/v4/posting/fbs/list',
        'code' => '500',
        'category' => 'server',
        'message' => 'Ozon API timeout',
        'occurred_at' => '2026-12-15 11:00:00',
    ]);

    $response = $this->actingAs($user)
        ->getJson('/api/cabinet/alerts?period=month&per_page=500')
        ->assertOk();
    $alerts = collect($response->json('data'));
    $byType = $alerts->groupBy(fn (array $alert): string => $alert['type']['key']);

    expect($byType->keys()->sort()->values()->all())
        ->toBe(['ad_drr', 'price_drop', 'review_unanswered', 'stock_low', 'sync_error'])
        ->and($byType['stock_low'][0]['created_at'])->toBe('2026-12-15 10:00:00')
        ->and($byType['ad_drr'][0]['created_at'])->toBe('2026-12-15 10:05:00')
        ->and($byType['review_unanswered'][0]['created_at'])->toBe('2026-12-15 10:10:00')
        ->and($byType['price_drop'][0]['created_at'])->toBe('2026-12-15 10:15:00')
        ->and($byType['sync_error'])->toHaveCount(1)
        ->and($byType['sync_error'][0]['created_at'])->toBe('2026-12-15 11:00:00')
        ->and($byType['sync_error'][0]['severity']['key'])->toBe('critical')
        ->and($byType['sync_error'][0]['description'])->toContain(__('mypolka.sync.error_categories.server'))
        ->and($byType['sync_error'][0]['description'])->toContain('Ozon API timeout')
        ->and($byType['sync_error'][0]['action_url'])->toBe(route('stores.operations', $store));
});

test('a successful later sync supersedes an Ozon sync error alert', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 14:30:00', 'UTC'));
    $user = User::factory()->create();
    $store = ozonAlertStore($user);

    ozonAlertRun($store, 'orders', SyncRun::STATUS_FAILED, '2026-12-15 11:00:00', [
        'error' => 'Ozon API timeout',
    ]);
    ozonAlertRun($store, 'orders', SyncRun::STATUS_SUCCESS, '2026-12-15 12:00:00');

    $alerts = collect($this->actingAs($user)
        ->getJson('/api/cabinet/alerts?period=month&per_page=500')
        ->assertOk()
        ->json('data'));

    expect($alerts->where('type.key', 'sync_error'))->toBeEmpty();
});

test('an Ozon alert resolution is stored in the database', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 14:30:00', 'UTC'));
    $user = User::factory()->create();
    $store = ozonAlertStore($user);
    $product = Product::query()->create([
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'external_product_id' => '500001',
        'offer_id' => 'MUG-350',
        'sku' => '500001',
        'name' => 'Nordic Mug',
        'price' => 800,
        'stock_available' => 10,
        'status' => 'active',
        'is_present' => true,
    ]);
    ProductPriceSnapshot::query()->create([
        'product_id' => $product->id,
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'external_product_id' => '500001',
        'sku' => '500001',
        'offer_id' => 'MUG-350',
        'snapshot_date' => '2026-12-01',
        'price' => 1000,
        'currency' => 'RUB',
    ]);
    ozonAlertRun($store, 'prices', SyncRun::STATUS_SUCCESS, '2026-12-15 10:15:00');

    $alert = collect($this->actingAs($user)
        ->getJson('/api/cabinet/alerts?period=month&per_page=500')
        ->assertOk()
        ->json('data'))->firstWhere('type.key', 'price_drop');

    expect($alert)->not->toBeNull();

    $this->actingAs($user)
        ->postJson(route('api.cabinet.alerts.resolve', ['alert' => $alert['id']]).'?period=month')
        ->assertOk()
        ->assertJsonPath('data.resolved', true);

    expect(AlertResolution::query()
        ->where('seller_id', $store->id)
        ->where('alert_id', $alert['id'])
        ->exists())->toBeTrue();

    $this->flushSession();

    $after = collect($this->actingAs($user)
        ->getJson('/api/cabinet/alerts?period=month&per_page=500')
        ->assertOk()
        ->json('data'))->firstWhere('id', $alert['id']);

    expect($after)->not->toBeNull()
        ->and($after['resolved'])->toBeTrue()
        ->and($after['status']['key'])->toBe('resolved')
        ->and($after['resolved_at_formatted'])->not->toBeNull();
});
