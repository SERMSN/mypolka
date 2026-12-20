<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Store limit
    |--------------------------------------------------------------------------
    |
    | The fallback limit is intentionally unlimited for now. A future
    | subscription plan can set users.store_limit per account, or replace the
    | StoreLimit service with a plan-aware implementation.
    |
    */
    'default_limit' => env('STORES_DEFAULT_LIMIT') !== null && env('STORES_DEFAULT_LIMIT') !== ''
        ? (int) env('STORES_DEFAULT_LIMIT')
        : null,

    'seed_demo_data' => (bool) env('STORES_SEED_DEMO_DATA', true),
];
