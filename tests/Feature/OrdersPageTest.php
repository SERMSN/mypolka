<?php

use App\Models\User;

test('the orders section renders the full async orders table and page size options', function () {
    $user = User::factory()->create();
    $seller = $user->seller()->create(['store_name' => 'Orders Store']);

    $order = $seller->orders()->create([
        'order_number' => 'ORD-SERVER-001',
        'customer_name' => 'Server Customer',
        'marketplace' => 'ozon',
        'status' => 'delivered',
        'total' => 1000,
        'items_count' => 1,
        'ordered_at' => now(),
    ]);

    $response = $this->actingAs($user)->get('/orders');

    $response->assertOk()
        ->assertSee('<title>Orders · myPolka</title>', false)
        ->assertSee('All orders across all marketplaces.')
        ->assertSee('x-data="ordersTable(', false)
        ->assertSee('Status')
        ->assertSee('Marketplace')
        ->assertSee('Rows per page')
        ->assertSee('name="per_page"', false)
        ->assertSee('value="10"', false)
        ->assertSee('value="30"', false)
        ->assertSee('value="50"', false)
        ->assertSee('value="100"', false)
        ->assertSee('value="500"', false)
        ->assertSee('href="/orders"', false)
        ->assertDontSee('Latest 10 orders across all marketplaces.')
        ->assertDontSee($order->order_number);
});
