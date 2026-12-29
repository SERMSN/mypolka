<?php

/**
 * Marketplace presentation metadata.
 *
 * Colors are also mirrored as CSS custom properties in resources/css/app.css
 * (`--color-marketplace-*`) so chart series and legend/table dots can share
 * the same palette through config and Tailwind utilities respectively.
 */
return [
    'wildberries' => [
        'enabled' => true,
        'label' => 'mypolka.marketplaces.wildberries',
        'short_label' => 'mypolka.marketplaces.short.wildberries',
        'color' => '#CB11AB',
        'dot_class' => 'bg-marketplace-wildberries',
        'connection' => [
            'api_key' => true,
            'client_id' => false,
        ],
    ],
    'ozon' => [
        'enabled' => true,
        'label' => 'mypolka.marketplaces.ozon',
        'short_label' => 'mypolka.marketplaces.short.ozon',
        'color' => '#005BFF',
        'dot_class' => 'bg-marketplace-ozon',
        'connection' => [
            'api_key' => true,
            'client_id' => true,
        ],
    ],
    'yandex_market' => [
        'enabled' => true,
        'label' => 'mypolka.marketplaces.yandex_market',
        'short_label' => 'mypolka.marketplaces.short.yandex_market',
        'color' => '#FFCC00',
        'dot_class' => 'bg-marketplace-yandex-market',
        'connection' => [
            'api_key' => true,
            'client_id' => false,
        ],
    ],
];
