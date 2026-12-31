<?php

use App\Services\Cache\CacheKeyClassifier;

test('cache keys are attributed to cache groups and stores', function () {
    $classifier = new CacheKeyClassifier;

    expect($classifier->classify('cabinet:read:v1:overview:store:8:version:month:ozon:ru:date:global'))
        ->toBe(['kind' => 'overview', 'store_ids' => [8]]);
    expect($classifier->classify('cabinet:read:v1:rows:product_rows:aggregate:8_12:version:month:ozon:ru:date:global'))
        ->toBe(['kind' => 'products', 'store_ids' => [8, 12]]);
    expect($classifier->classify('cabinet:read:v1:rows:report_insights_abc:store:8:version:month:ozon:ru:date:global'))
        ->toBe(['kind' => 'reports', 'store_ids' => [8]]);
    expect($classifier->classify('cabinet:read:v1:rows:review_insights:store:8:version:month:ozon:ru:date:global'))
        ->toBe(['kind' => 'reviews', 'store_ids' => [8]]);
    expect($classifier->classify('cabinet:read:v1:rows:order_insights:store:8:version:month:ozon:ru:date:global'))
        ->toBe(['kind' => 'orders', 'store_ids' => [8]]);
    expect($classifier->classify('cabinet:read:v1:analytics:stock_rows:store:8:version:month:ozon:ru:date:global'))
        ->toBe(['kind' => 'stocks', 'store_ids' => [8]]);
    expect($classifier->classify('cabinet:read:v1:version:store:8'))
        ->toBe(['kind' => 'service', 'store_ids' => [8]]);
    expect($classifier->classify('ozon:performance:token:8'))
        ->toBe(['kind' => 'performance_token', 'store_ids' => [8]]);
    expect($classifier->classify('ozon:rate:8:global'))
        ->toBe(['kind' => 'rate_limit', 'store_ids' => [8]]);
    expect($classifier->classify('cabinet-report:last:8:orders'))
        ->toBe(['kind' => 'reports', 'store_ids' => [8]]);
    expect($classifier->classify('admin.system.scheduler_last_run'))
        ->toBe(['kind' => 'scheduler', 'store_ids' => []]);
    expect($classifier->classify('something:unknown'))
        ->toBe(['kind' => 'other', 'store_ids' => []]);
});
