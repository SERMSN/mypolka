@props(['metrics'])
@php
    $cards = [
        ['key' => 'revenue', 'icon' => 'bar-chart'],
        ['key' => 'orders', 'icon' => 'box'],
        ['key' => 'average', 'icon' => 'target'],
        ['key' => 'units', 'icon' => 'users'],
    ];
@endphp

<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 md:gap-6 xl:grid-cols-4">
    @foreach ($cards as $card)
        <x-main.dashboard.ecommerce.metrics.metric-card
            :title="__('mypolka.dashboard.metrics.' . $card['key'])"
            :value="$metrics[$card['key']]['value']"
            :change="$metrics[$card['key']]['change']"
            :direction="$metrics[$card['key']]['direction']"
        >
            <x-slot:icon>
                <x-dynamic-component :component="'svg.' . $card['icon']" />
            </x-slot:icon>
            <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                {{ __('mypolka.dashboard.metrics.previous') }}
            </p>
        </x-main.dashboard.ecommerce.metrics.metric-card>
    @endforeach
</div>
