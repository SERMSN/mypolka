<?php

use App\Models\User;

test('the account menu links to profile and stores without a duplicate account settings item', function () {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Menu Store']);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('Edit profile')
        ->assertSee('Store settings')
        ->assertSee('href="'.route('stores.index').'"', false)
        ->assertDontSee('Support')
        ->assertDontSee('Account settings');
});

test('seller pages render one main heading', function () {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Heading Store', 'marketplace' => 'ozon']);

    foreach ([
        '/dashboard',
        '/orders',
        '/products',
        '/advertising',
        '/stocks',
        '/prices',
        '/reviews',
        '/alerts',
        '/finance',
        '/unit-economics',
        '/product-cards',
        '/reports',
        '/stores',
        '/stores/create',
        '/profile',
    ] as $path) {
        $html = $this->actingAs($user)->get($path)->assertOk()->getContent();

        expect(substr_count($html, '<h1'))->toBe(1, "Expected one h1 on {$path}");
    }
});

test('page breadcrumbs are aligned to the start of the page', function () {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Breadcrumb Store']);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('mb-6 flex flex-wrap items-center justify-start gap-3', false);
});

test('the products page renders the async insights and catalog table shell', function () {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Catalog Store']);

    $response = $this->actingAs($user)->get('/products');

    $response->assertOk()
        ->assertSee('<title>Products · myPolka</title>', false)
        ->assertSee('Catalog, prices, stock and sales across marketplaces.')
        ->assertSee('x-data="cabinetInsights(', false)
        ->assertSee('x-data="cabinetTable(', false)
        ->assertSee('xl:grid-cols-6', false)
        ->assertSee('md:grid-cols-[220px_minmax(0,1fr)]', false)
        ->assertSee('Product')
        ->assertSee('Store')
        ->assertSee('Price')
        ->assertSee('Cost')
        ->assertSee('Margin')
        ->assertSee('Units')
        ->assertSee('Revenue')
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
        ->assertSee('md:grid-cols-[220px_minmax(0,1fr)]', false)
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
        ->assertSee('md:grid-cols-[220px_minmax(0,1fr)]', false)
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

test('the advertising page renders summary, campaign table and detail modal', function () {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Ad Store']);

    $response = $this->actingAs($user)->get('/advertising');

    $response->assertOk()
        ->assertSee('<title>Advertising · myPolka</title>', false)
        ->assertSee('Campaign spend, ad revenue and DRR for the selected period.')
        ->assertSee('x-data="cabinetSummary(', false)
        ->assertSee('x-data="cabinetTable(', false)
        ->assertSee('x-data="advertisingDetailDialog(', false)
        ->assertSee('Top campaigns by spend')
        ->assertSee('Campaign')
        ->assertSee('Spend')
        ->assertSee('Revenue')
        ->assertSee('DRR')
        ->assertSee('CTR')
        ->assertSee('CPC')
        ->assertSee('Orders')
        ->assertSee('All statuses')
        ->assertSee('All types')
        ->assertSee('Campaign details')
        ->assertSee('Daily budget')
        ->assertSee('No campaigns found')
        ->assertSee('href="/advertising"', false);
});

test('the prices page renders insights, price table and history modal', function () {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Price Store']);

    $response = $this->actingAs($user)->get('/prices');

    $response->assertOk()
        ->assertSee('<title>Prices · myPolka</title>', false)
        ->assertSee('Current prices, changes and history across marketplaces.')
        ->assertSee('x-data="cabinetInsights(', false)
        ->assertSee('x-data="cabinetTable(', false)
        ->assertSee('md:grid-cols-[220px_minmax(0,1fr)]', false)
        ->assertSee('x-data="priceHistoryDialog(', false)
        ->assertSee('Product')
        ->assertSee('Price')
        ->assertSee('Change')
        ->assertSee('Min')
        ->assertSee('Max')
        ->assertSee('Updated')
        ->assertSee('Price history')
        ->assertSee('Current price')
        ->assertSee('Latest prices')
        ->assertSee('No prices found')
        ->assertSee('href="/prices"', false);
});

test('the reviews page renders summary, rating distribution, table and reply modal', function () {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Review Store']);

    $response = $this->actingAs($user)->get('/reviews');

    $response->assertOk()
        ->assertSee('<title>Reviews · myPolka</title>', false)
        ->assertSee('Ratings, responses and customer feedback.')
        ->assertSee('x-data="cabinetSummary(', false)
        ->assertSee('x-data="cabinetTable(', false)
        ->assertSee('x-data="reviewReplyDialog(', false)
        ->assertSee('Rating distribution')
        ->assertSee('Waiting for reply')
        ->assertSee('All ratings')
        ->assertSee('All responses')
        ->assertSee('Reply to review')
        ->assertSee('Your answer')
        ->assertSee('No reviews found')
        ->assertSee('href="/reviews"', false);
});

test('the alerts page renders summary, filters, table and resolve modal', function () {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Alert Store']);

    $response = $this->actingAs($user)->get('/alerts');

    $response->assertOk()
        ->assertSee('<title>Alerts · myPolka</title>', false)
        ->assertSee('Operational signals that need your attention.')
        ->assertSee('x-data="cabinetSummary(', false)
        ->assertSee('x-data="cabinetTable(', false)
        ->assertSee('x-data="alertResolveDialog(', false)
        ->assertSee('Severity')
        ->assertSee('Event')
        ->assertSee('Type')
        ->assertSee('Created')
        ->assertSee('Status')
        ->assertSee('All severities')
        ->assertSee('All types')
        ->assertSee('All statuses')
        ->assertSee('Resolve alert')
        ->assertSee('No alerts found')
        ->assertSee('href="/alerts"', false);
});

test('the unit economics page renders summary, table and detail modal', function () {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Economics Store']);

    $this->actingAs($user)
        ->get('/unit-economics')
        ->assertOk()
        ->assertSee('<title>Unit economics · myPolka</title>', false)
        ->assertSee('Price structure, margin and profit scenarios for the selected period.')
        ->assertSee('x-data="cabinetSummary(', false)
        ->assertSee('x-data="cabinetTable(', false)
        ->assertSee('x-data="unitEconomicsDetailDialog(', false)
        ->assertSee('Price composition')
        ->assertSee('Growth potential')
        ->assertSee('Expenses')
        ->assertSee('Profit / unit')
        ->assertSee('Breakdown')
        ->assertSee('What makes up profit')
        ->assertSee('No products with sales for the selected period')
        ->assertSee('size-9 shrink-0 items-center justify-center rounded-lg', false)
        ->assertSee("card.icon === 'percent'", false)
        ->assertSee('href="/unit-economics"', false);
});

test('the product cards page renders insights, filters, table and detail modal', function () {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Cards Store']);

    $this->actingAs($user)
        ->get('/product-cards')
        ->assertOk()
        ->assertSee('<title>Product cards · myPolka</title>', false)
        ->assertSee('Card completeness, content rating and improvement hints across marketplaces.')
        ->assertSee('x-data="cabinetInsights(', false)
        ->assertSee('x-data="cabinetTable(', false)
        ->assertSee('md:grid-cols-[220px_minmax(0,1fr)]', false)
        ->assertSee('x-data="productCardDetailDialog(', false)
        ->assertSee('Completeness')
        ->assertSee('Content rating')
        ->assertSee('Issues')
        ->assertSee('All ratings')
        ->assertSee('All fields')
        ->assertSee('Review')
        ->assertSee('Product card review')
        ->assertSee('No product cards found')
        ->assertSee('href="/product-cards"', false);
});

test('the reports page renders report cards and export actions', function () {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Reports Store']);

    $this->actingAs($user)
        ->get('/reports')
        ->assertOk()
        ->assertSee('<title>Reports · myPolka</title>', false)
        ->assertSee('Download orders, products and finance data for the selected period.')
        ->assertSee('x-data="cabinetSummary(', false)
        ->assertSee('reports/export', false)
        ->assertSee('CSV')
        ->assertSee('XLSX')
        ->assertSee('Exports use the selected period and marketplace.')
        ->assertSee('href="/reports"', false);
});

test('the sidebar exposes the stage 3 tools section', function () {
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Tools Store']);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('Tools')
        ->assertSee('Unit economics')
        ->assertSee('Product cards')
        ->assertSee('Reports')
        ->assertSee('href="/unit-economics"', false)
        ->assertSee('href="/product-cards"', false)
        ->assertSee('href="/reports"', false);
});

test('guests cannot access the new cabinet pages', function () {
    $this->get('/products')->assertRedirect('/login');
    $this->get('/stocks')->assertRedirect('/login');
    $this->get('/finance')->assertRedirect('/login');
    $this->get('/advertising')->assertRedirect('/login');
    $this->get('/prices')->assertRedirect('/login');
    $this->get('/reviews')->assertRedirect('/login');
    $this->get('/alerts')->assertRedirect('/login');
    $this->get('/unit-economics')->assertRedirect('/login');
    $this->get('/product-cards')->assertRedirect('/login');
    $this->get('/reports')->assertRedirect('/login');
});
