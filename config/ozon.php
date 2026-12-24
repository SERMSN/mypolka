<?php

$sellerBaseUrl = rtrim((string) env('OZON_SELLER_API_URL', 'https://api-seller.ozon.ru'), '/');
$performanceBaseUrl = rtrim((string) env('OZON_PERFORMANCE_API_URL', 'https://api-performance.ozon.ru'), '/');

return [
    'seller_base_url' => $sellerBaseUrl,
    'performance_base_url' => $performanceBaseUrl,
    'timeout' => (int) env('OZON_TIMEOUT', 10),
    'connect_timeout' => (int) env('OZON_CONNECT_TIMEOUT', 5),
];
