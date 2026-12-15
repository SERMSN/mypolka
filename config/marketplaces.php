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
        'label' => 'mypolka.marketplaces.wildberries',
        'color' => '#CB11AB',
        'dot_class' => 'bg-marketplace-wildberries',
    ],
    'ozon' => [
        'label' => 'mypolka.marketplaces.ozon',
        'color' => '#005BFF',
        'dot_class' => 'bg-marketplace-ozon',
    ],
    'yandex_market' => [
        'label' => 'mypolka.marketplaces.yandex_market',
        'color' => '#FFCC00',
        'dot_class' => 'bg-marketplace-yandex-market',
    ],
];
