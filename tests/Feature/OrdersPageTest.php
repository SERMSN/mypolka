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
        ->assertSee('All orders matching the selected filter.')
        ->assertSee('x-data="cabinetSummary(', false)
        ->assertSee('x-data="ordersTable(', false)
        ->assertSee('size-9 shrink-0 items-center justify-center rounded-lg', false)
        ->assertSee('aria-label="Cabinet filter"', false)
        ->assertSee('1 month')
        ->assertSee('Status')
        ->assertSee('Marketplace')
        ->assertSee('type="search"', false)
        ->assertSee('aria-label="Search"', false)
        ->assertSee('Rows per page')
        ->assertSee('name="per_page"', false)
        ->assertSee('value="10"', false)
        ->assertSee('value="30"', false)
        ->assertSee('value="50"', false)
        ->assertSee('value="100"', false)
        ->assertSee('value="500"', false)
        ->assertSee('href="/orders"', false)
        ->assertDontSee('Latest 10 orders for the selected filter.')
        ->assertDontSee($order->order_number);
});
