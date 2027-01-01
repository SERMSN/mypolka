<?php

$baseUrls = [
    'common' => rtrim((string) env('WB_COMMON_API_URL', 'https://common-api.wildberries.ru'), '/'),
    'content' => rtrim((string) env('WB_CONTENT_API_URL', 'https://content-api.wildberries.ru'), '/'),
    'prices' => rtrim((string) env('WB_PRICES_API_URL', 'https://discounts-prices-api.wildberries.ru'), '/'),
    'marketplace' => rtrim((string) env('WB_MARKETPLACE_API_URL', 'https://marketplace-api.wildberries.ru'), '/'),
    'analytics' => rtrim((string) env('WB_ANALYTICS_API_URL', 'https://seller-analytics-api.wildberries.ru'), '/'),
    'finance' => rtrim((string) env('WB_FINANCE_API_URL', 'https://finance-api.wildberries.ru'), '/'),
    'returns' => rtrim((string) env('WB_RETURNS_API_URL', 'https://returns-api.wildberries.ru'), '/'),
    'promotion' => rtrim((string) env('WB_PROMOTION_API_URL', 'https://advert-api.wildberries.ru'), '/'),
    'feedbacks' => rtrim((string) env('WB_FEEDBACKS_API_URL', 'https://feedbacks-api.wildberries.ru'), '/'),
    'statistics' => rtrim((string) env('WB_STATISTICS_API_URL', 'https://statistics-api.wildberries.ru'), '/'),
];

return [
    /*
    |--------------------------------------------------------------------------
    | Per-API base URLs
    |--------------------------------------------------------------------------
    |
    | Wildberries exposes several API hosts. Local development points each one
    | at the Stage 4 mock through WB_*_API_URL env overrides.
    |
    */
    'base_urls' => $baseUrls,

    'timeout' => (int) env('WB_TIMEOUT', 10),
    'connect_timeout' => (int) env('WB_CONNECT_TIMEOUT', 5),

    'sync' => [
        'timeout' => (int) env('WB_SYNC_TIMEOUT', 900),
        'types' => [
            'catalog' => [
                'enabled' => true,
                'frequency_minutes' => (int) env('WB_SYNC_CATALOG_MINUTES', 1440),
            ],
            'prices' => [
                'enabled' => true,
                'frequency_minutes' => (int) env('WB_SYNC_PRICES_MINUTES', 60),
            ],
            'stocks' => [
                'enabled' => true,
                'frequency_minutes' => (int) env('WB_SYNC_STOCKS_MINUTES', 60),
            ],
            'orders' => [
                'enabled' => true,
                'frequency_minutes' => (int) env('WB_SYNC_ORDERS_MINUTES', 15),
                'lookback_days' => (int) env('WB_SYNC_ORDERS_LOOKBACK_DAYS', 30),
            ],
            'returns' => [
                'enabled' => true,
                'frequency_minutes' => (int) env('WB_SYNC_RETURNS_MINUTES', 30),
                'lookback_days' => (int) env('WB_SYNC_RETURNS_LOOKBACK_DAYS', 30),
            ],
            'finance' => [
                'enabled' => true,
                'frequency_minutes' => (int) env('WB_SYNC_FINANCE_MINUTES', 60),
                'lookback_days' => (int) env('WB_SYNC_FINANCE_LOOKBACK_DAYS', 30),
            ],
            'advertising' => [
                'enabled' => true,
                'frequency_minutes' => (int) env('WB_SYNC_ADVERTISING_MINUTES', 60),
                'lookback_days' => (int) env('WB_SYNC_ADVERTISING_LOOKBACK_DAYS', 30),
                'max_period_days' => (int) env('WB_SYNC_ADVERTISING_MAX_PERIOD_DAYS', 31),
            ],
            'reviews' => [
                'enabled' => true,
                'frequency_minutes' => (int) env('WB_SYNC_REVIEWS_MINUTES', 60),
                'lookback_days' => (int) env('WB_SYNC_REVIEWS_LOOKBACK_DAYS', 30),
                'incremental_days' => (int) env('WB_SYNC_REVIEWS_INCREMENTAL_DAYS', 3),
            ],
            'ratings' => [
                'enabled' => true,
                'frequency_minutes' => (int) env('WB_SYNC_RATINGS_MINUTES', 1440),
                'lookback_days' => (int) env('WB_SYNC_RATINGS_LOOKBACK_DAYS', 30),
            ],
        ],
        'reconciliation_frequency_minutes' => (int) env('WB_SYNC_RECONCILIATION_MINUTES', 10080),
        'retry' => [
            'max_attempts' => (int) env('WB_SYNC_MAX_ATTEMPTS', 3),
            'base_delay_seconds' => (int) env('WB_SYNC_BASE_DELAY_SECONDS', 5),
            'max_delay_seconds' => (int) env('WB_SYNC_MAX_DELAY_SECONDS', 300),
        ],
    ],
];
