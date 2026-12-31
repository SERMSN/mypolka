<?php

namespace App\Services;

use App\Models\Seller;
use App\Services\Cabinet\CabinetReadCache;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class DemoDataService
{
    public function __construct(private readonly CabinetReadCache $cache) {}

    private const PRODUCTS = [
        ['name' => 'Ceramic Mug 350 ml', 'sku' => 'MUG-350', 'price' => 790],
        ['name' => 'Wireless Earbuds Pro', 'sku' => 'AUD-PRO', 'price' => 5490],
        ['name' => 'Cotton Hoodie', 'sku' => 'HDY-001', 'price' => 2990],
        ['name' => 'Desk Lamp', 'sku' => 'LMP-101', 'price' => 1890],
        ['name' => 'Travel Mug 450 ml', 'sku' => 'TMG-450', 'price' => 1290],
        ['name' => 'Skincare Set', 'sku' => 'SKN-SET', 'price' => 3490],
        ['name' => 'Phone Case', 'sku' => 'PHN-CSE', 'price' => 590],
        ['name' => 'Kitchen Scale', 'sku' => 'KSC-001', 'price' => 1490],
        ['name' => 'Yoga Mat', 'sku' => 'YGA-MAT', 'price' => 2190],
        ['name' => 'Everyday Backpack 20L', 'sku' => 'BAG-20L', 'price' => 3990],
    ];

    private const CUSTOMERS = [
        'Anna Petrova',
        'Mikhail Ivanov',
        'Elena Smirnova',
        'Dmitry Kuznetsov',
        'Olga Volkova',
        'Sergey Morozov',
        'Tatiana Novikova',
        'Alexey Fedorov',
        'Maria Belova',
        'Ivan Orlov',
    ];

    /**
     * Fill a seller workspace with deterministic demo orders for the last 180 days.
     */
    public function seedForSeller(Seller $seller): void
    {
        if ($seller->data_source !== 'demo' || $seller->orders()->exists()) {
            return;
        }

        mt_srand(crc32('mypolka-demo-'.$seller->id));

        DB::transaction(function () use ($seller): void {
            $now = CarbonImmutable::now();
            $sequence = 0;

            for ($daysAgo = 180; $daysAgo >= 0; $daysAgo--) {
                $date = $now->subDays($daysAgo);
                $ordersToday = mt_rand(1, 3);

                // A modest lift in the most recent month keeps the demo trend
                // realistic instead of producing a hockey-stick comparison.
                if ($daysAgo <= 30 && mt_rand(1, 100) <= 30) {
                    $ordersToday++;
                }

                for ($i = 0; $i < $ordersToday; $i++) {
                    $sequence++;

                    $marketplaceRoll = mt_rand(1, 100);
                    $marketplace = $seller->marketplace ?: (
                        $marketplaceRoll <= 45
                            ? 'wildberries'
                            : ($marketplaceRoll <= 80 ? 'ozon' : 'yandex_market')
                    );

                    $statusRoll = mt_rand(1, 100);
                    $status = match (true) {
                        $statusRoll <= 55 => 'delivered',
                        $statusRoll <= 67 => 'processing',
                        $statusRoll <= 75 => 'shipped',
                        $statusRoll <= 90 => 'cancelled',
                        default => 'returned',
                    };

                    $orderedAt = $date->setTime(mt_rand(8, 21), mt_rand(0, 59));
                    if ($orderedAt->isFuture()) {
                        $orderedAt = $now->subMinutes(mt_rand(1, 180));
                    }

                    $this->createOrder($seller, $sequence, $marketplace, $status, $orderedAt);
                }
            }
        });

        $this->cache->invalidateStore($seller->getKey());
    }

    /**
     * Append additional demo orders for an existing store, up to the current date.
     */
    public function appendOrdersForSeller(Seller $seller, int $count): int
    {
        if ($seller->data_source !== 'demo' || $count < 1) {
            return 0;
        }

        $now = CarbonImmutable::now();
        $start = $now->subDays(179)->startOfDay();
        $sequence = $this->nextOrderSequence($seller);

        mt_srand(crc32('mypolka-extra-'.$seller->id.'-'.$now->timestamp));

        DB::transaction(function () use ($seller, $count, $now, $start, $sequence): void {
            for ($i = 0; $i < $count; $i++) {
                if ($i === $count - 1) {
                    $orderedAt = $now;
                } else {
                    $orderedAt = $start
                        ->addDays(mt_rand(0, 179))
                        ->setTime(mt_rand(8, 21), mt_rand(0, 59));

                    if ($orderedAt->gt($now)) {
                        $orderedAt = $now->subMinutes(mt_rand(1, 180));
                    }
                }

                $marketplaceRoll = mt_rand(1, 100);
                $marketplace = $seller->marketplace ?: (
                    $marketplaceRoll <= 45
                        ? 'wildberries'
                        : ($marketplaceRoll <= 80 ? 'ozon' : 'yandex_market')
                );

                $statusRoll = mt_rand(1, 100);
                $status = match (true) {
                    $statusRoll <= 55 => 'delivered',
                    $statusRoll <= 67 => 'processing',
                    $statusRoll <= 75 => 'shipped',
                    $statusRoll <= 90 => 'cancelled',
                    default => 'returned',
                };

                $this->createOrder($seller, $sequence + $i, $marketplace, $status, $orderedAt);
            }
        });

        $this->cache->invalidateStore($seller->getKey());

        return $count;
    }

    private function createOrder(
        Seller $seller,
        int $sequence,
        string $marketplace,
        string $status,
        CarbonImmutable $orderedAt,
    ): void {
        $items = [];
        $itemsCount = 0;
        $total = 0.0;

        $lineCount = mt_rand(1, 3);
        for ($line = 0; $line < $lineCount; $line++) {
            $product = self::PRODUCTS[mt_rand(0, count(self::PRODUCTS) - 1)];
            $quantity = mt_rand(1, 3);

            $items[] = [
                'product_name' => $product['name'],
                'sku' => $product['sku'],
                'quantity' => $quantity,
                'price' => $product['price'],
            ];

            $itemsCount += $quantity;
            $total += $product['price'] * $quantity;
        }

        $order = $seller->orders()->create([
            'order_number' => sprintf('MP-%d-%05d', $seller->id, $sequence),
            'customer_name' => self::CUSTOMERS[mt_rand(0, count(self::CUSTOMERS) - 1)],
            'marketplace' => $marketplace,
            'status' => $status,
            'total' => $total,
            'items_count' => $itemsCount,
            'ordered_at' => $orderedAt,
        ]);

        $order->items()->createMany($items);
    }

    private function nextOrderSequence(Seller $seller): int
    {
        $prefix = 'MP-'.$seller->id.'-';

        $max = $seller->orders()
            ->where('order_number', 'like', $prefix.'%')
            ->pluck('order_number')
            ->reduce(function (int $carry, string $number) use ($prefix): int {
                $suffix = substr($number, strlen($prefix));

                return ctype_digit($suffix) ? max($carry, (int) $suffix) : $carry;
            }, 0);

        return $max + 1;
    }
}
