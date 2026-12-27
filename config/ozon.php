<?php

$sellerBaseUrl = rtrim((string) env('OZON_SELLER_API_URL', 'https://api-seller.ozon.ru'), '/');
$performanceBaseUrl = rtrim((string) env('OZON_PERFORMANCE_API_URL', 'https://api-performance.ozon.ru'), '/');

return [
    'seller_base_url' => $sellerBaseUrl,
    'performance_base_url' => $performanceBaseUrl,
    'timeout' => (int) env('OZON_TIMEOUT', 10),
    'connect_timeout' => (int) env('OZON_CONNECT_TIMEOUT', 5),
    'sync' => [
        'timeout' => (int) env('OZON_SYNC_TIMEOUT', 900),
        'types' => [
            'catalog' => [
                'enabled' => true,
                'frequency_minutes' => (int) env('OZON_SYNC_CATALOG_MINUTES', 1440),
            ],
            'prices' => [
                'enabled' => true,
                'frequency_minutes' => (int) env('OZON_SYNC_PRICES_MINUTES', 60),
            ],
            'stocks' => [
                'enabled' => true,
                'frequency_minutes' => (int) env('OZON_SYNC_STOCKS_MINUTES', 60),
            ],
            'orders' => [
                'enabled' => true,
                'frequency_minutes' => (int) env('OZON_SYNC_ORDERS_MINUTES', 15),
                'lookback_days' => (int) env('OZON_SYNC_ORDERS_LOOKBACK_DAYS', 365),
            ],
            'returns' => [
                'enabled' => true,
                'frequency_minutes' => (int) env('OZON_SYNC_RETURNS_MINUTES', 30),
                'lookback_days' => (int) env('OZON_SYNC_RETURNS_LOOKBACK_DAYS', 365),
            ],
            'finance' => [
                'enabled' => true,
                'frequency_minutes' => (int) env('OZON_SYNC_FINANCE_MINUTES', 60),
                'lookback_days' => (int) env('OZON_SYNC_FINANCE_LOOKBACK_DAYS', 30),
                'types_ttl_minutes' => (int) env('OZON_SYNC_FINANCE_TYPES_TTL_MINUTES', 1440),
            ],
            'advertising' => [
                'enabled' => true,
                'frequency_minutes' => (int) env('OZON_SYNC_ADVERTISING_MINUTES', 60),
                'lookback_days' => (int) env('OZON_SYNC_ADVERTISING_LOOKBACK_DAYS', 365),
                'max_report_days' => (int) env('OZON_PERFORMANCE_REPORT_MAX_DAYS', 62),
                'poll_interval_seconds' => (int) env('OZON_PERFORMANCE_REPORT_POLL_SECONDS', 2),
                'max_polls' => (int) env('OZON_PERFORMANCE_REPORT_MAX_POLLS', 30),
            ],
            'reviews' => [
                'enabled' => true,
                'frequency_minutes' => (int) env('OZON_SYNC_REVIEWS_MINUTES', 60),
                'lookback_days' => (int) env('OZON_SYNC_REVIEWS_LOOKBACK_DAYS', 365),
                'incremental_days' => (int) env('OZON_SYNC_REVIEWS_INCREMENTAL_DAYS', 3),
            ],
        ],
        'reconciliation_frequency_minutes' => (int) env('OZON_SYNC_RECONCILIATION_MINUTES', 10080),
        'retry' => [
            'max_attempts' => (int) env('OZON_SYNC_MAX_ATTEMPTS', 3),
            'base_delay_seconds' => (int) env('OZON_SYNC_BASE_DELAY_SECONDS', 5),
            'max_delay_seconds' => (int) env('OZON_SYNC_MAX_DELAY_SECONDS', 300),
        ],
        'rate_limit' => [
            'enabled' => (bool) env('OZON_RATE_LIMIT_ENABLED', true),
            'global' => [
                'max_attempts' => (int) env('OZON_RATE_LIMIT_GLOBAL_MAX', 50),
                'decay_seconds' => (int) env('OZON_RATE_LIMIT_GLOBAL_DECAY', 1),
            ],
            'methods' => [
                'v1/analytics/turnover/stocks' => [
                    'max_attempts' => 1,
                    'decay_seconds' => 60,
                ],
            ],
            'max_wait_seconds' => (int) env('OZON_RATE_LIMIT_MAX_WAIT', 5),
        ],
    ],
];
