<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\DemoDataService;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $user = User::firstOrCreate(
            ['email' => 'demo@mypolka.test'],
            [
                'name' => 'Demo Seller',
                'phone' => '79990000001',
                'inn' => '123456789012',
                'password' => 'password',
            ],
        );

        $seller = $user->seller ?? $user->seller()->create([
            'store_name' => 'Nordic Home',
        ]);

        app(DemoDataService::class)->seedForSeller($seller);
        app(SubscriptionService::class)->backfillExistingAccounts();
    }
}
