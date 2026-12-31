<?php

namespace Database\Seeders;

use App\Models\User;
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

        $user->stores()->firstOrCreate(
            ['client_id' => '1000003'],
            [
                'store_name' => 'Хозтовары',
                'marketplace' => 'ozon',
                'data_source' => 'ozon',
                'connection_status' => 'unchecked',
                'api_key' => 'mock-ozon-household-api-key',
                'performance_client_id' => 'mock-performance-household@advertising.performance.ozon.ru',
                'performance_client_secret' => 'mock-performance-household-secret',
            ],
        );

        app(SubscriptionService::class)->backfillExistingAccounts();
    }
}
