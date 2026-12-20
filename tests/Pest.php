<?php

use App\Models\Order;
use App\Models\User;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(Tests\TestCase::class)
    ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * Creates an order for the seller owned by the user, optionally with line items.
 *
 * @param  array<string, mixed>  $overrides
 * @param  list<array<string, mixed>>  $items
 */
function createCabinetOrder(User $user, array $overrides = [], array $items = []): Order
{
    static $sequence = 0;
    $sequence++;

    $order = $user->ensureSeller()->orders()->create(array_merge([
        'order_number' => sprintf('CAB-%04d', $sequence),
        'customer_name' => 'Cabinet Customer',
        'marketplace' => 'ozon',
        'status' => 'delivered',
        'total' => 100,
        'items_count' => 1,
        'ordered_at' => now(),
    ], $overrides));

    foreach ($items as $item) {
        $order->items()->create(array_merge([
            'product_name' => 'Test Product',
            'sku' => 'MUG-350',
            'quantity' => 1,
            'price' => $order->total,
        ], $item));
    }

    return $order;
}

/**
 * Seeds two sellers' listings (two SKUs across marketplaces) for stage 2 tests.
 */
function seedMarketingCabinet(): User
{
    $user = User::factory()->create();
    $user->seller()->create(['store_name' => 'Marketing Store']);

    createCabinetOrder($user, [
        'marketplace' => 'ozon',
        'total' => 1000,
        'items_count' => 2,
        'ordered_at' => now()->subDays(5),
    ], [
        ['product_name' => 'Nordic Mug', 'sku' => 'MUG-350', 'quantity' => 2, 'price' => 500],
    ]);

    createCabinetOrder($user, [
        'marketplace' => 'wildberries',
        'total' => 2000,
        'items_count' => 2,
        'ordered_at' => now()->subDays(4),
    ], [
        ['product_name' => 'Studio Headphones', 'sku' => 'AUD-PRO', 'quantity' => 2, 'price' => 1000],
    ]);

    return $user;
}
