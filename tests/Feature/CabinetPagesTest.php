<?php

use App\Models\User;

test('the products page renders the async insights and catalog table shell', function () {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Catalog Store']);

    $response = $this->actingAs($user)->get('/products');

    $response->assertOk()
        ->assertSee('<title>Products · myPolka</title>', false)
        ->assertSee('Catalog, prices, stock and sales across marketplaces.')
        ->assertSee('x-data="cabinetInsights(', false)
        ->assertSee('x-data="cabinetTable(', false)
        ->assertSee('Product')
        ->assertSee('Price')
        ->assertSee('Cost')
        ->assertSee('Margin')
        ->assertSee('Status')
        ->assertSee('All statuses')
        ->assertSee('No products found')
        ->assertSee('No data for the selected period')
        ->assertSee('href="/products"', false)
        ->assertSee('href="/stocks"', false)
        ->assertSee('href="/finance"', false);
});

test('the stocks page renders the async insights and warehouse table shell', function () {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Warehouse Store']);

    $response = $this->actingAs($user)->get('/stocks');

    $response->assertOk()
        ->assertSee('<title>Stocks · myPolka</title>', false)
        ->assertSee('Stock levels, sales velocity and incoming supply.')
        ->assertSee('x-data="cabinetInsights(', false)
        ->assertSee('x-data="cabinetTable(', false)
        ->assertSee('Product')
        ->assertSee('Store')
        ->assertSee('Warehouse')
        ->assertSee('Available')
        ->assertSee('Sales / day')
        ->assertSee('Days of stock')
        ->assertSee('In transit')
        ->assertSee('All warehouses')
        ->assertSee('Ozon · Khorugvino')
        ->assertSee('No stock data found');
});

test('the finance page renders the async insights and finance ledger shell', function () {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Finance Store']);

    $response = $this->actingAs($user)->get('/finance');

    $response->assertOk()
        ->assertSee('<title>Finance · myPolka</title>', false)
        ->assertSee('Cash movements, fees and payouts.')
        ->assertSee('x-data="cabinetInsights(', false)
        ->assertSee('x-data="cabinetTable(', false)
        ->assertSee('Date')
        ->assertSee('Operation')
        ->assertSee('Amount')
        ->assertSee('Store')
        ->assertSee('Description')
        ->assertSee('Document')
        ->assertSee('All types')
        ->assertSee('All stores')
        ->assertSee('Finance Store · Ozon #1')
        ->assertSee('No operations found');
});

test('guests cannot access the new cabinet pages', function () {
    $this->get('/products')->assertRedirect('/login');
    $this->get('/stocks')->assertRedirect('/login');
    $this->get('/finance')->assertRedirect('/login');
});
