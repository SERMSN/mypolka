<?php

use App\Models\User;
use App\Support\Format;

test('the dashboard shows seller metrics, charts and the latest orders snapshot', function () {
    $user = User::factory()->create();
    $seller = $user->seller()->create(['store_name' => 'My Store']);

    $order = $seller->orders()->create([
        'order_number' => 'MP-1-00001',
        'customer_name' => 'Anna Petrova',
        'marketplace' => 'ozon',
        'status' => 'delivered',
        'total' => 12345,
        'items_count' => 2,
        'ordered_at' => now()->subDay(),
    ]);

    $order->items()->create([
        'product_name' => 'Smart Mug',
        'sku' => 'MUG-1',
        'quantity' => 2,
        'price' => 6172.50,
    ]);

    $otherUser = User::factory()->create();
    $otherSeller = $otherUser->seller()->create(['store_name' => 'Other Store']);
    $otherSeller->orders()->create([
        'order_number' => 'OTHER-0001',
        'marketplace' => 'wildberries',
        'status' => 'delivered',
        'total' => 99999,
        'items_count' => 1,
        'ordered_at' => now()->subDay(),
    ]);

    $response = $this->actingAs($user)->get('/dashboard');

    $response->assertOk()
        ->assertSee('My Store')
        ->assertSee('Revenue (30 days)')
        ->assertSee('Orders (30 days)')
        ->assertSee(Format::currency(12345))
        ->assertSee('data-dashboard-chart="seller-revenue"', false)
        ->assertSee('data-dashboard-chart="seller-marketplaces"', false)
        ->assertSee('#005BFF')
        ->assertSee('MP-1-00001')
        ->assertSee('Anna Petrova')
        ->assertSee('Smart Mug')
        ->assertSee('Ozon')
        ->assertSee('Latest 10 orders across all marketplaces.')
        ->assertSee('All orders')
        ->assertSee(route('orders.index'), false)
        ->assertSee('href="'.route('orders.index').'"', false)
        ->assertDontSee('x-data="ordersTable(', false)
        ->assertDontSee(route('api.orders'), false)
        ->assertDontSee('data-slot="pagination"', false)
        ->assertDontSee('OTHER-0001')
        ->assertDontSee('Other Store');
});

test('the dashboard shows at most the ten latest orders', function () {
    $user = User::factory()->create();
    $seller = $user->seller()->create(['store_name' => 'Store']);

    foreach (range(1, 12) as $i) {
        $seller->orders()->create([
            'order_number' => sprintf('REC-%02d', $i),
            'customer_name' => 'Customer '.$i,
            'marketplace' => 'ozon',
            'status' => 'delivered',
            'total' => $i * 100,
            'items_count' => 1,
            'ordered_at' => now()->subDays(12 - $i),
        ]);
    }

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('REC-12')
        ->assertSee('REC-03')
        ->assertDontSee('REC-01')
        ->assertDontSee('REC-02');
});

test('the dashboard handles a workspace without orders', function () {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Empty Store']);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('No orders yet')
        ->assertSee('No revenue yet')
        ->assertSee('No marketplace data yet');
});
