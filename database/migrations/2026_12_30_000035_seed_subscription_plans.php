<?php

use App\Models\SubscriptionPlan;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $plans = [
            [
                'code' => 'trial',
                'name' => ['ru' => 'Пробный период', 'en' => 'Trial'],
                'description' => ['ru' => 'Полный доступ на время пробного периода', 'en' => 'Full access during the trial period'],
                'price_monthly' => 0,
                'max_stores' => 1,
                'max_marketplaces' => 1,
                'max_products' => null,
                'is_public' => false,
                'is_active' => true,
                'sort_order' => 0,
            ],
            [
                'code' => 'start',
                'name' => ['ru' => 'Старт', 'en' => 'Start'],
                'description' => ['ru' => '1 маркетплейс и 50 товаров', 'en' => '1 marketplace and 50 products'],
                'price_monthly' => 990,
                'max_stores' => 1,
                'max_marketplaces' => 1,
                'max_products' => 50,
                'is_public' => true,
                'is_active' => true,
                'sort_order' => 10,
            ],
            [
                'code' => 'standard',
                'name' => ['ru' => 'Стандарт', 'en' => 'Standard'],
                'description' => ['ru' => '2 маркетплейса и 300 товаров', 'en' => '2 marketplaces and 300 products'],
                'price_monthly' => 2990,
                'max_stores' => 2,
                'max_marketplaces' => 2,
                'max_products' => 300,
                'is_public' => true,
                'is_active' => true,
                'sort_order' => 20,
            ],
            [
                'code' => 'pro',
                'name' => ['ru' => 'Про', 'en' => 'Pro'],
                'description' => ['ru' => 'до 10 магазинов и 750 товаров', 'en' => 'up to 10 stores and 750 products'],
                'price_monthly' => 5590,
                'max_stores' => 10,
                'max_marketplaces' => 3,
                'max_products' => 750,
                'is_public' => true,
                'is_active' => true,
                'sort_order' => 30,
            ],
        ];

        foreach ($plans as $plan) {
            SubscriptionPlan::query()->firstOrCreate(['code' => $plan['code']], $plan);
        }
    }

    public function down(): void
    {
        SubscriptionPlan::query()
            ->whereIn('code', ['trial', 'start', 'standard', 'pro'])
            ->delete();
    }
};
