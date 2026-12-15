<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\DemoDataService;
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
                'password' => 'password',
            ],
        );

        $seller = $user->seller ?? $user->seller()->create([
            'store_name' => 'Nordic Home',
        ]);

        app(DemoDataService::class)->seedForSeller($seller);
    }
}
