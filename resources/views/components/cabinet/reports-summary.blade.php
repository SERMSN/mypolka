@use('Illuminate\Support\Js')

@php
    $exportBase = route('reports.export');
    $reports = [
        ['type' => 'orders', 'icon' => 'page'],
        ['type' => 'products', 'icon' => 'box'],
        ['type' => 'finance', 'icon' => 'wallet'],
    ];
@endphp

<div x-data="cabinetSummary({{ Js::from([
    'endpoint' => route('api.cabinet.reports.insights'),
    'labels' => [
        'loadError' => __('mypolka.cabinet.table.load_error'),
        'sessionExpired' => __('mypolka.cabinet.table.session_expired'),
    ],
]) }})" x-init="boot()" x-on:cabinet-filter-changed.window="onFilterChanged()"
    x-on:cabinet-data-changed.window="refresh()">
    <div x-show="error" x-cloak>
        <x-ui.alert variant="destructive" class="p-4">
            <x-svg.octagon-alert class="size-5" />
            <x-ui.alert.description>
                <span x-text="error"></span>
                <x-ui.button type="button" variant="link" size="xs" class="ms-2 align-baseline" x-on:click="retry()">
                    {{ __('mypolka.cabinet.table.retry') }}
                </x-ui.button>
            </x-ui.alert.description>
        </x-ui.alert>
    </div>

    <div x-show="!error">
        <div x-show="loading" class="grid grid-cols-1 gap-4 md:grid-cols-3" aria-hidden="true">
            @for ($i = 0; $i < 3; $i++)
                <div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3">
                    <div class="flex items-center gap-3">
                        <x-ui.skeleton class="size-11 rounded-xl" />
                        <div class="space-y-2">
                            <x-ui.skeleton class="h-4 w-28" />
                            <x-ui.skeleton class="h-6 w-16" />
                        </div>
                    </div>
                    <x-ui.skeleton class="mt-4 h-4 w-full" />
                    <x-ui.skeleton class="mt-2 h-4 w-2/3" />
                    <x-ui.skeleton class="mt-4 h-9 w-32 rounded-lg" />
                </div>
            @endfor
        </div>

        <div x-show="!loading" x-cloak class="grid grid-cols-1 gap-4 md:grid-cols-3">
            <p class="text-sm text-gray-500 md:col-span-3 dark:text-gray-400">
                {{ __('mypolka.fields.period') }}:
                <span class="font-medium text-gray-700 dark:text-gray-300" x-text="data.period_label"></span>
                <span class="mx-1 text-gray-300 dark:text-gray-600">·</span>
                {{ __('mypolka.fields.marketplace') }}:
                <span class="font-medium text-gray-700 dark:text-gray-300" x-text="data.marketplace_label"></span>
            </p>

            @foreach ($reports as $report)
                <section class="flex flex-col rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3">
                    <div class="flex items-start gap-3">
                        <div class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-400">
                            <x-dynamic-component :component="'svg.'.$report['icon']" class="size-5" />
                        </div>
                        <div class="min-w-0">
                            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                                {{ __('mypolka.cabinet.reports.types.'.$report['type'].'.label') }}
                            </h2>
                            <p class="mt-1 text-sm text-gray-500 tabular-nums dark:text-gray-400">
                                <span x-text="((data.counts || {})['{{ $report['type'] }}'] || 0)"></span>
                                {{ __('mypolka.cabinet.reports.records') }}
                            </p>
                        </div>
                    </div>

                    <p class="mt-4 flex-1 text-sm leading-6 text-gray-500 dark:text-gray-400">
                        {{ __('mypolka.cabinet.reports.types.'.$report['type'].'.description') }}
                    </p>

                    <div class="mt-4 text-xs text-gray-400 dark:text-gray-500">
                        <span x-show="((data.last_exports || {})['{{ $report['type'] }}'] || null)" x-cloak>
                            {{ __('mypolka.cabinet.reports.actions.last_export') }}:
                            <span x-text="((data.last_exports || {})['{{ $report['type'] }}'] || '')"></span>
                        </span>
                        <span x-show="!((data.last_exports || {})['{{ $report['type'] }}'] || null)" x-cloak>
                            {{ __('mypolka.cabinet.reports.actions.no_export') }}
                        </span>
                    </div>

                    <div class="mt-4 flex flex-wrap gap-2">
                        <x-ui.button as="a" variant="outline" size="sm"
                            x-bind:href="'{{ $exportBase }}?type={{ $report['type'] }}&format=csv' + ($store.cabinetFilter.queryString() ? '&' + $store.cabinetFilter.queryString() : '')"
                            download>
                            {{ __('mypolka.cabinet.reports.actions.csv') }}
                        </x-ui.button>
                        <x-ui.button as="a" variant="default" size="sm"
                            x-bind:href="'{{ $exportBase }}?type={{ $report['type'] }}&format=xlsx' + ($store.cabinetFilter.queryString() ? '&' + $store.cabinetFilter.queryString() : '')"
                            download>
                            {{ __('mypolka.cabinet.reports.actions.xlsx') }}
                        </x-ui.button>
                    </div>
                </section>
            @endforeach
        </div>
    </div>
</div>
