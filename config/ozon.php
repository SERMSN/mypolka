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
        ],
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
