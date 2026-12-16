@php
    $cards = [
        [
            'key' => 'revenue',
            'icon' => 'bar-chart',
            'icon_class' => 'bg-brand-50 text-brand-500 dark:bg-brand-500/10 dark:text-brand-400',
        ],
        [
            'key' => 'orders',
            'icon' => 'box',
            'icon_class' => 'bg-green-50 text-green-600 dark:bg-green-500/15 dark:text-green-500',
        ],
        [
            'key' => 'average',
            'icon' => 'target',
            'icon_class' => 'bg-amber-50 text-amber-600 dark:bg-amber-500/15 dark:text-orange-400',
        ],
        [
            'key' => 'net_profit',
            'icon' => 'wallet',
            'icon_class' => 'bg-brand-50 text-brand-500 dark:bg-brand-500/10 dark:text-brand-400',
        ],
    ];
@endphp

<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 md:gap-6 xl:grid-cols-4">
    @foreach ($cards as $card)
        <div class="rounded-2xl border border-gray-200 bg-white p-5 md:p-6 dark:border-gray-800 dark:bg-white/3">
            <div class="flex h-12 w-12 items-center justify-center rounded-xl {{ $card['icon_class'] }} [&>svg]:size-6">
                <x-dynamic-component :component="'svg.' . $card['icon']" />
            </div>

            <div class="mt-5 flex items-end justify-between gap-3">
                <div class="min-w-0">
                    <span class="text-sm text-gray-500 dark:text-gray-400">
                        {{ __('mypolka.dashboard.metrics.' . $card['key']) }}
                    </span>
                    <x-ui.skeleton x-show="loading" class="mt-2 h-6 w-24" />
                    <h4 x-show="!loading" x-cloak
                        class="mt-2 text-lg font-bold text-gray-800 dark:text-white/90"
                        x-text="metrics.{{ $card['key'] }}.value"></h4>
                </div>

                <div class="flex shrink-0 items-center">
                    <x-ui.skeleton x-show="loading" class="h-6 w-16 rounded-full" />
                    <x-ui.badge x-show="!loading && metrics.{{ $card['key'] }}.change && metrics.{{ $card['key'] }}.direction === 'up'"
                        x-cloak color="success" title="{{ __('mypolka.dashboard.metrics.previous') }}">
                        <x-svg.arrow-up class="size-3.5" />
                        <span x-text="metrics.{{ $card['key'] }}.change"></span>
                    </x-ui.badge>
                    <x-ui.badge x-show="!loading && metrics.{{ $card['key'] }}.change && metrics.{{ $card['key'] }}.direction === 'down'"
                        x-cloak color="error" title="{{ __('mypolka.dashboard.metrics.previous') }}">
                        <x-svg.arrow-down class="size-3.5 text-error-500" />
                        <span x-text="metrics.{{ $card['key'] }}.change"></span>
                    </x-ui.badge>
                </div>
            </div>

            <x-ui.skeleton x-show="loading" class="mt-3 h-3 w-40" />
            <p x-show="!loading" x-cloak class="mt-3 text-xs leading-5 text-gray-500 dark:text-gray-400"
                x-text="metrics.{{ $card['key'] }}.meta"></p>
        </div>
    @endforeach
</div>
