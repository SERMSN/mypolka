<?php

use App\Models\User;

test('the dashboard renders the async filtered overview shell with the full widget set', function () {
    $user = User::factory()->create();
    $seller = $user->seller()->create(['store_name' => 'My Store']);
    $seller->orders()->create([
        'order_number' => 'MP-1-00001',
        'customer_name' => 'Anna Petrova',
        'marketplace' => 'ozon',
        'status' => 'delivered',
        'total' => 12345,
        'items_count' => 2,
        'ordered_at' => now()->subDay(),
    ]);

    $response = $this->actingAs($user)->get('/dashboard');

    $response->assertOk()
        ->assertSee('My Store')
        ->assertSee('cabinetOverview', false)
        ->assertSee('Revenue')
        ->assertSee('Average order value')
        ->assertSee('Net profit')
        ->assertSee('vs previous period')
        ->assertSee('Revenue and net profit')
        ->assertSee('Daily, for the selected period.')
        ->assertSee('Requires attention')
        ->assertSee('Everything is under control')
        ->assertSee('Channels')
        ->assertSee('Advertising')
        ->assertDontSee('Monthly goal')
        ->assertSeeInOrder(['What changed', 'Requires attention'])
        ->assertSee('ABC analysis')
        ->assertSee('What changed')
        ->assertSee('Top products by revenue')
        ->assertSee('Revenue structure')
        ->assertSee('Stores')
        ->assertSee('pathLength="100"', false)
        ->assertSee('aria-label="Cabinet filter"', false)
        ->assertSee('aria-label="Marketplace"', false)
        ->assertDontSee('Demo data')
        ->assertDontSee('Edit store profile')
        ->assertSee('1 month')
        ->assertSee('7 days')
        ->assertSee('14 days')
        ->assertSee('1 quarter')
        ->assertSee('90 days')
        ->assertSee('1 year')
        ->assertDontSee('Units sold')
        ->assertDontSee('MP-1-00001')
        ->assertDontSee('x-data="ordersTable(', false)
        ->assertDontSee(route('api.orders'), false);
});

test('the dashboard shell is usable without orders', function () {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Empty Store']);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('Empty Store')
        ->assertSee('Net profit')
        ->assertDontSee('Monthly goal')
        ->assertDontSee('No monthly goal has been set.')
        ->assertSee('Revenue structure');
});
