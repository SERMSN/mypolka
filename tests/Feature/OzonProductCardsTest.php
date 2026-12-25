<?php

use App\Models\Product;
use App\Models\Seller;
use App\Models\User;
use App\Support\Format;

function stage44CardStore(User $user): Seller
{
    return $user->stores()->create([
        'store_name' => 'Ozon Cards Store',
        'marketplace' => 'ozon',
        'data_source' => 'ozon',
        'client_id' => '1000001',
        'api_key' => 'mock-ozon-api-key',
        'connection_status' => 'connected',
    ]);
}

function stage44CardProduct(Seller $store, string $sku, array $overrides = []): Product
{
    return Product::query()->create(array_merge([
        'seller_id' => $store->id,
        'marketplace' => 'ozon',
        'external_product_id' => 'stage44-card-'.$sku,
        'offer_id' => $sku,
        'sku' => $sku,
        'name' => 'Nordic Mug 450 ml',
        'brand' => 'Nordic Home',
        'price' => 1000,
        'currency' => 'RUB',
        'stock_available' => 10,
        'photo_count' => 3,
        'video_count' => 0,
        'description_length' => 200,
        'characteristics_count' => 4,
        'has_photo' => true,
        'has_video' => true,
        'has_barcode' => true,
        'has_seo_title' => false,
        'has_seo_description' => false,
        'content_rating' => 88.0,
        'status' => 'active',
        'is_present' => true,
        'archived' => false,
        'cost' => null,
    ], $overrides));
}

test('the Ozon product card uses the real-data checklist and content rating', function () {
    $user = User::factory()->create();
    $store = stage44CardStore($user);
    stage44CardProduct($store, 'MUG-350', [
        'name' => 'Nordic Mug 450 ml',
        'video_count' => 0,
        'has_video' => true,
        'content_rating' => 88.0,
    ]);

    $response = $this->actingAs($user)
        ->getJson('/api/cabinet/product-cards/ozon:MUG-350?period=month')
        ->assertOk()
        ->assertJsonPath('data.name', 'Nordic Mug 450 ml')
        ->assertJsonPath('data.content.supports_seo', false)
        ->assertJsonPath('data.content.supports_content_rating', true)
        ->assertJsonPath('data.content.has_video', true)
        ->assertJsonPath('data.content.content_rating_formatted', Format::number(88.0, 1).' / 100');

    $checks = collect($response->json('data.quality.checks'));
    $keys = $checks->pluck('key');

    expect($checks)->toHaveCount(8)
        ->and($keys)->toContain('content')
        ->and($keys)->not->toContain('seo')
        ->and($keys)->not->toContain('cost')
        ->and($checks->firstWhere('key', 'video')['ok'])->toBeTrue()
        ->and($checks->firstWhere('key', 'content')['ok'])->toBeTrue();

    $rows = collect($this->actingAs($user)
        ->getJson('/api/cabinet/product-cards?period=month&per_page=500')
        ->assertOk()
        ->json('data'));

    expect($rows->firstWhere('id', 'ozon:MUG-350')['missing_keys'])->not->toContain('seo')
        ->and($rows->firstWhere('id', 'ozon:MUG-350')['missing_keys'])->not->toContain('cost');
});

test('an Ozon card without a content rating or video reports those checks as missing', function () {
    $user = User::factory()->create();
    $store = stage44CardStore($user);
    stage44CardProduct($store, 'MUG-350', [
        'content_rating' => null,
        'has_video' => false,
        'video_count' => 1,
    ]);

    $response = $this->actingAs($user)
        ->getJson('/api/cabinet/product-cards/ozon:MUG-350?period=month')
        ->assertOk()
        ->assertJsonPath('data.content.supports_content_rating', true)
        ->assertJsonPath('data.content.content_rating_formatted', '—');

    $checks = collect($response->json('data.quality.checks'));

    expect($checks->firstWhere('key', 'video')['ok'])->toBeFalse()
        ->and($checks->firstWhere('key', 'content')['ok'])->toBeFalse();

    $this->actingAs($user)
        ->getJson('/api/cabinet/product-cards?period=month&missing=content&per_page=500')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);

    $this->actingAs($user)
        ->getJson('/api/cabinet/product-cards?period=month&missing=video&per_page=500')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);

    $this->actingAs($user)
        ->getJson('/api/cabinet/product-cards?period=month&missing=seo&per_page=500')
        ->assertOk()
        ->assertJsonPath('meta.total', 0);
});
