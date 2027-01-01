<?php

use App\Models\AdCampaign;
use App\Models\AdCampaignStat;
use App\Models\FinanceAccrual;
use App\Models\MarketplaceReview;
use App\Models\Product;
use App\Models\ProductStockSnapshot;
use App\Models\Seller;
use App\Models\SyncRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

function mixedWbStore(User $user, string $label, string $sku, float $total): Seller
{
    $store = $user->stores()->create([
        'store_name' => $label.' Store',
        'marketplace' => 'wildberries',
        'data_source' => 'wb',
        'connection_status' => 'connected',
        'api_key' => 'wb-key-'.$sku,
    ]);

    $product = Product::query()->create([
        'seller_id' => $store->id,
        'marketplace' => 'wildberries',
        'external_product_id' => 'product-'.$sku,
        'offer_id' => 'offer-'.$sku,
        'sku' => $sku,
        'name' => $label.' Product',
        'price' => 1000,
        'currency' => 'RUB',
        'stock_available' => 10,
        'in_transit' => 1,
        'is_present' => true,
        'archived' => false,
        'has_photo' => true,
        'has_barcode' => true,
        'has_video' => true,
        'description_length' => 100,
        'characteristics_count' => 5,
        'content_rating' => 85,
        'status' => 'active',
    ]);

    ProductStockSnapshot::query()->create([
        'product_id' => $product->id,
        'seller_id' => $store->id,
        'marketplace' => 'wildberries',
        'external_product_id' => 'product-'.$sku,
        'sku' => $sku,
        'offer_id' => 'offer-'.$sku,
        'warehouse_id' => 202,
        'warehouse_name' => 'WB Склад',
        'scheme' => 'fbs',
        'snapshot_date' => now()->toDateString(),
        'present' => 10,
        'reserved' => 0,
        'available' => 10,
        'in_transit' => 1,
        'is_current' => true,
    ]);

    $order = $store->orders()->create([
        'order_number' => 'WB-'.$sku,
        'customer_name' => 'Customer',
        'marketplace' => 'wildberries',
        'status' => 'delivered',
        'total' => $total,
        'items_count' => 1,
        'ordered_at' => now()->subDay(),
    ]);
    $order->items()->create([
        'product_name' => $label.' Product',
        'sku' => $sku,
        'offer_id' => 'offer-'.$sku,
        'quantity' => 1,
        'price' => $total,
    ]);

    FinanceAccrual::query()->create([
        'seller_id' => $store->id,
        'marketplace' => 'wildberries',
        'external_key' => 'wb-sale-'.$sku,
        'accrual_date' => now()->subDay()->toDateString(),
        'type_name' => 'Sale',
        'amount' => $total,
        'currency' => 'RUB',
        'category' => 'sale',
        'posting_number' => 'WB-'.$sku,
    ]);

    MarketplaceReview::query()->create([
        'seller_id' => $store->id,
        'marketplace' => 'wildberries',
        'external_review_id' => 'wb-review-'.$sku,
        'sku' => $sku,
        'product_name' => $label.' Product',
        'rating' => 5,
        'text' => 'Good',
        'status' => 'NEW',
        'answered' => false,
        'order_status' => 'DELIVERED',
        'published_at' => now()->subDay(),
    ]);

    $campaign = AdCampaign::query()->create([
        'seller_id' => $store->id,
        'marketplace' => 'wildberries',
        'external_campaign_id' => 'wb-campaign-'.$sku,
        'name' => $label.' Campaign',
        'type' => 'search',
        'raw_type' => '9',
        'payment_type' => 'CPC',
        'status' => 'active',
        'raw_status' => '9',
        'currency' => 'RUB',
        'starts_at' => now()->subDays(10),
        'ends_at' => now()->addDays(10),
    ]);

    AdCampaignStat::query()->create([
        'seller_id' => $store->id,
        'campaign_id' => $campaign->id,
        'marketplace' => 'wildberries',
        'date' => now()->subDay()->toDateString(),
        'impressions' => 100,
        'clicks' => 10,
        'spend' => 100,
        'orders' => 1,
        'revenue' => $total,
    ]);

    return $store;
}

test('an all-stores scope aggregates mixed Ozon and Wildberries data and keeps source filters', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC'));

    $user = User::factory()->create();
    $ozon = allStoresOzonStore($user, 'Ozon', 'MIX-OZ', 1000);
    $wb = mixedWbStore($user, 'WB', 'MIX-WB', 2000);

    $this->actingAs($user)
        ->post(route('stores.activate-all'))
        ->assertRedirect(route('dashboard'));

    $this->getJson('/api/orders/insights?period=month')
        ->assertOk()
        ->assertJsonPath('data.totals.orders', 2)
        ->assertJsonPath('data.totals.revenue', 3000)
        ->assertJsonPath('data.totals.cancelled_returned', 0);

    $this->getJson('/api/orders?period=month&per_page=100')
        ->assertOk()
        ->assertJsonPath('meta.total', 2);
    $this->getJson('/api/orders?period=month&per_page=100&marketplace=ozon')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);
    $this->getJson('/api/orders?period=month&per_page=100&marketplace=wildberries')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);

    foreach ([
        '/api/cabinet/products?period=month&per_page=100',
        '/api/cabinet/prices?period=month&per_page=100',
        '/api/cabinet/stocks?period=month&per_page=100',
        '/api/cabinet/finance?period=month&per_page=100',
        '/api/cabinet/reviews?period=month&per_page=100',
        '/api/cabinet/advertising?period=month&per_page=100',
        '/api/cabinet/product-cards?period=month&per_page=100',
        '/api/cabinet/unit-economics?period=month&per_page=100',
    ] as $url) {
        $this->getJson($url)
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->getJson($url.'&marketplace=ozon')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
        $this->getJson($url.'&marketplace=wildberries')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
    }

    $this->getJson('/api/cabinet/overview?period=month')
        ->assertOk()
        ->assertJsonPath('data.metrics.orders.raw', 2)
        ->assertJsonPath('data.metrics.revenue.raw', 3000)
        ->assertJsonPath('data.stores.accounts_count', 2)
        ->assertJsonCount(2, 'data.stores.rows')
        ->assertJsonFragment(['code' => 'ozon'])
        ->assertJsonFragment(['code' => 'wildberries']);

    $this->getJson('/api/cabinet/overview?period=month&marketplace=ozon')
        ->assertOk()
        ->assertJsonPath('data.metrics.orders.raw', 1)
        ->assertJsonPath('data.metrics.revenue.raw', 1000);

    $this->getJson('/api/cabinet/overview?period=month&marketplace=wildberries')
        ->assertOk()
        ->assertJsonPath('data.metrics.orders.raw', 1)
        ->assertJsonPath('data.metrics.revenue.raw', 2000);

    $this->getJson('/api/cabinet/products/insights?period=month')
        ->assertOk()
        ->assertJsonFragment(['key' => 'channel_ozon', 'value' => '1'])
        ->assertJsonFragment(['key' => 'channel_wildberries', 'value' => '1']);

    $this->getJson('/api/cabinet/finance/insights?period=month')
        ->assertOk()
        ->assertJsonPath('data.cards.0.value', "RUB\u{00A0}3,000")
        ->assertJsonPath('data.cards.3.value', '2');

    $this->getJson('/api/cabinet/reviews/insights?period=month')
        ->assertOk()
        ->assertJsonPath('data.cards.0.value', '2')
        ->assertJsonPath('data.cards.1.value', '2');

    $this->getJson('/api/cabinet/alerts?period=month&per_page=100')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);
    $this->getJson('/api/cabinet/counters?period=month')
        ->assertOk()
        ->assertJsonPath('data.reviews', 2)
        ->assertJsonPath('data.alerts', 1);

    $ozonRun = SyncRun::query()->create([
        'seller_id' => $ozon->id,
        'marketplace' => 'ozon',
        'type' => 'catalog',
        'mode' => 'manual',
        'status' => SyncRun::STATUS_FAILED,
        'error' => 'Ozon sync failed',
        'records' => 0,
        'finished_at' => now(),
    ]);
    $wbRun = SyncRun::query()->create([
        'seller_id' => $wb->id,
        'marketplace' => 'wildberries',
        'type' => 'catalog',
        'mode' => 'manual',
        'status' => SyncRun::STATUS_FAILED,
        'error' => 'WB sync failed',
        'records' => 0,
        'finished_at' => now(),
    ]);

    Cache::flush();

    $this->getJson('/api/cabinet/alerts?period=month&per_page=100')
        ->assertOk()
        ->assertJsonPath('meta.total', 3)
        ->assertJsonFragment(['id' => 'sync_error|run|'.$ozonRun->id])
        ->assertJsonFragment(['id' => 'sync_error|run|'.$wbRun->id]);
    $this->getJson('/api/cabinet/alerts?period=month&per_page=100&marketplace=ozon')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonFragment(['id' => 'sync_error|run|'.$ozonRun->id])
        ->assertJsonMissing(['id' => 'sync_error|run|'.$wbRun->id]);
    $this->getJson('/api/cabinet/alerts?period=month&per_page=100&marketplace=wildberries')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonFragment(['id' => 'sync_error|run|'.$wbRun->id])
        ->assertJsonMissing(['id' => 'sync_error|run|'.$ozonRun->id]);

    $this->getJson('/api/cabinet/reports/insights?period=month')
        ->assertOk()
        ->assertJsonPath('data.counts.orders', 2)
        ->assertJsonPath('data.counts.products', 2)
        ->assertJsonPath('data.counts.finance', 2);

    $this->getJson('/api/cabinet/finance?period=month&per_page=100&store=wildberries-'.$wb->id)
        ->assertOk()
        ->assertJsonPath('meta.total', 1);
    $this->getJson('/api/cabinet/finance?period=month&per_page=100&store=ozon-'.$ozon->id)
        ->assertOk()
        ->assertJsonPath('meta.total', 1);

    $this->getJson('/api/cabinet/advertising/wb-campaign-MIX-WB')
        ->assertOk()
        ->assertJsonPath('data.name', 'WB Campaign');
    $this->getJson('/api/cabinet/advertising/campaign-MIX-OZ')
        ->assertOk()
        ->assertJsonPath('data.name', 'Ozon Campaign');

    foreach (['orders' => 3, 'products' => 3, 'finance' => 3] as $type => $lines) {
        $this->get('/reports/export?type='.$type.'&format=csv&period=month')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    $csv = $this->get('/reports/export?type=orders&format=csv&period=month')
        ->assertOk()
        ->streamedContent();
    $this->assertStringContainsString('WB-MIX-WB', $csv);
    $this->assertStringContainsString('ORDER-MIX-OZ', $csv);
});
