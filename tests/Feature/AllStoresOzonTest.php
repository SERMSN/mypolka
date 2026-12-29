<?php

use App\Models\AdCampaign;
use App\Models\AdCampaignStat;
use App\Models\FinanceAccrual;
use App\Models\MarketplaceReview;
use App\Models\Product;
use App\Models\ProductStockSnapshot;
use App\Models\Seller;
use App\Models\User;
use Carbon\CarbonImmutable;

function allStoresOzonStore(User $user, string $label, string $sku, float $total): Seller
{
    $store = $user->stores()->create([
        'store_name' => $label.' Store',
        'marketplace' => 'ozon',
        'data_source' => 'ozon',
        'connection_status' => 'connected',
        'client_id' => 'client-'.$sku,
        'api_key' => 'key-'.$sku,
    ]);

    $product = Product::query()->create([
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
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
        'marketplace' => 'ozon',
        'external_product_id' => 'product-'.$sku,
        'sku' => $sku,
        'offer_id' => 'offer-'.$sku,
        'warehouse_id' => 101,
        'warehouse_name' => 'Хоругвино',
        'scheme' => 'fbo',
        'snapshot_date' => now()->toDateString(),
        'present' => 10,
        'reserved' => 0,
        'available' => 10,
        'in_transit' => 1,
        'is_current' => true,
    ]);

    $order = $store->orders()->create([
        'order_number' => 'ORDER-'.$sku,
        'customer_name' => 'Customer',
        'marketplace' => 'ozon',
        'status' => 'delivered',
        'total' => $total,
        'items_count' => 1,
        'ordered_at' => now()->subDay(),
    ]);
    $order->items()->create([
        'product_name' => $label.' Product',
        'sku' => $sku,
        'quantity' => 1,
        'price' => $total,
    ]);

    FinanceAccrual::query()->create([
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'external_key' => 'sale-'.$sku,
        'accrual_date' => now()->subDay()->toDateString(),
        'type_id' => 1,
        'type_name' => 'Sale',
        'amount' => $total,
        'currency' => 'RUB',
        'category' => 'POSTING',
        'posting_number' => 'ORDER-'.$sku,
    ]);

    MarketplaceReview::query()->create([
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'external_review_id' => 'review-'.$sku,
        'sku' => $sku,
        'product_name' => $label.' Product',
        'rating' => 5,
        'text' => 'Good',
        'status' => 'NEW',
        'order_status' => 'DELIVERED',
        'published_at' => now()->subDay(),
    ]);

    $campaign = AdCampaign::query()->create([
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'external_campaign_id' => 'campaign-'.$sku,
        'name' => $label.' Campaign',
        'type' => 'sku',
        'payment_type' => 'CPC',
        'status' => 'active',
        'currency' => 'RUB',
        'starts_at' => now()->subDays(10),
        'ends_at' => now()->addDays(10),
    ]);

    AdCampaignStat::query()->create([
        'seller_id' => $store->id,
        'campaign_id' => $campaign->id,
        'marketplace' => 'ozon',
        'date' => now()->subDay()->toDateString(),
        'impressions' => 100,
        'clicks' => 10,
        'spend' => 100,
        'orders' => 1,
        'revenue' => $total,
    ]);

    return $store;
}

test('all stores mode aggregates two real Ozon stores and keeps marketplace and store filters', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC'));

    $user = User::factory()->create();
    $first = allStoresOzonStore($user, 'Nordic', 'ALL-OZ-1', 1000);
    $second = allStoresOzonStore($user, 'Auto', 'ALL-OZ-2', 2000);

    $this->actingAs($user)
        ->post(route('stores.activate-all'))
        ->assertRedirect(route('dashboard'));

    $this->getJson('/api/orders?period=month&per_page=100')
        ->assertOk()
        ->assertJsonPath('meta.total', 2);

    $this->getJson('/api/orders?period=month&per_page=100&marketplace=wildberries')
        ->assertOk()
        ->assertJsonPath('meta.total', 0);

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
            ->assertJsonPath('meta.total', 2);

        $this->getJson($url.'&marketplace=wildberries')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    $this->getJson('/api/cabinet/overview?period=month')
        ->assertOk()
        ->assertJsonPath('data.metrics.orders.raw', 2)
        ->assertJsonPath('data.stores.accounts_count', 2)
        ->assertJsonCount(2, 'data.stores.rows');

    $this->getJson('/api/cabinet/overview?period=month&marketplace=wildberries')
        ->assertOk()
        ->assertJsonPath('data.metrics.orders.raw', 0);

    $this->getJson('/api/cabinet/finance?period=month&per_page=100&store=ozon-'.$first->id)
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.store_id', 'ozon-'.$first->id);

    $this->getJson('/api/cabinet/finance?period=month&per_page=100&store=ozon-'.$second->id)
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.store_id', 'ozon-'.$second->id);

    $this->get('/products?period=month')
        ->assertOk()
        ->assertSee("setMarketplace('wildberries')", false)
        ->assertSee("setMarketplace('ozon')", false);
});

test('an empty non-Ozon store does not break real Ozon aggregation in all stores mode', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC'));

    $user = User::factory()->create();
    $first = allStoresOzonStore($user, 'Nordic', 'MIX-1', 1000);
    $second = allStoresOzonStore($user, 'Auto', 'MIX-2', 2000);
    $user->stores()->create([
        'store_name' => 'Future Marketplace',
        'marketplace' => 'wildberries',
        'data_source' => 'none',
    ]);

    $this->actingAs($user)
        ->post(route('stores.activate-all'))
        ->assertRedirect(route('dashboard'));

    $this->getJson('/api/cabinet/products?period=month&per_page=100')
        ->assertOk()
        ->assertJsonPath('meta.total', 2);

    $this->getJson('/api/cabinet/finance?period=month&per_page=100')
        ->assertOk()
        ->assertJsonPath('meta.total', 2);

    $this->getJson('/api/cabinet/overview?period=month')
        ->assertOk()
        ->assertJsonPath('data.metrics.orders.raw', 2);

    $ids = $this->getJson('/api/cabinet/products?period=month&per_page=100')
        ->assertOk()
        ->json('data.*.store_id');

    expect($ids)->toContain('ozon-'.$first->id)
        ->and($ids)->toContain('ozon-'.$second->id);
});
