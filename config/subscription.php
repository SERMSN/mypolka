<?php

return [
    'trial_days' => (int) env('SUBSCRIPTION_TRIAL_DAYS', 14),
    'expired_visible_products' => (int) env('SUBSCRIPTION_EXPIRED_VISIBLE_PRODUCTS', 2),
    'annual_discount_percent' => (int) env('SUBSCRIPTION_ANNUAL_DISCOUNT_PERCENT', 10),
    'existing_account_plan' => env('SUBSCRIPTION_EXISTING_PLAN', 'standard'),
    'existing_account_months' => (int) env('SUBSCRIPTION_EXISTING_MONTHS', 1),
];
