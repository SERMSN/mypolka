<?php

return [
    'analytics' => [
        'ads_rate' => 0.074,
        'storage_rate' => 0.01,
        'tax_rate' => 0.06,
        'low_margin_percent' => 15.0,
    ],
    'finance' => [
        'storage_rate' => 0.01,
        'payout_share' => 0.55,
    ],
    'stock' => [
        'low_days' => 7,
        'warning_days' => 14,
        'critical_days' => 3,
    ],
    'overview' => [
        'ads_threshold' => 25.0,
        'ads_warning_threshold' => 15.0,
    ],
    'cache' => [
        'enabled' => (bool) env('CABINET_CACHE_ENABLED', true),
        'overview_ttl' => (int) env('CABINET_OVERVIEW_CACHE_TTL', 300),
        'counters_ttl' => (int) env('CABINET_COUNTERS_CACHE_TTL', 120),
        'analytics_ttl' => (int) env('CABINET_ANALYTICS_CACHE_TTL', 300),
    ],
    'advertising' => [
        'drr_threshold' => 25.0,
        'drr_warning_threshold' => 15.0,
    ],
    'unit_economics' => [
        'drr_threshold' => 25.0,
        'drr_warning_threshold' => 10.0,
    ],
    'alerts' => [
        'ad_drr_threshold' => 25.0,
        'ad_drr_critical_threshold' => 40.0,
        'unanswered_reviews_critical_count' => 10,
    ],
    'demo' => [
        'commission_rates' => [
            'wildberries' => 0.19,
            'ozon' => 0.15,
            'yandex_market' => 0.14,
        ],
        'logistics_costs' => [
            'wildberries' => 95.0,
            'ozon' => 80.0,
            'yandex_market' => 75.0,
        ],
        'marketplace_account_counts' => [
            'ozon' => 2,
            'wildberries' => 2,
            'yandex_market' => 1,
        ],
        'marketplace_account_weights' => [
            'ozon' => [0.58, 0.42],
            'wildberries' => [0.55, 0.45],
            'yandex_market' => [1.0],
        ],
    ],
];
