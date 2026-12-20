@use('Illuminate\Support\Js')

@php
    $dialogConfig = [
        'endpoint' => route('api.cabinet.unit-economics.show', ['listing' => '__ID__']),
        'labels' => [
            'loadError' => __('mypolka.cabinet.table.load_error'),
            'sessionExpired' => __('mypolka.cabinet.table.session_expired'),
        ],
    ];
@endphp

<div x-data="unitEconomicsDetailDialog({{ Js::from($dialogConfig) }})">
    <x-ui.dialog @open-unit-economics-details.window="load($event.detail.id); show()">
        <x-ui.dialog.content class="max-h-[90vh] overflow-y-auto sm:max-w-4xl">
            <x-ui.dialog.header>
                <x-ui.dialog.title>{{ __('mypolka.cabinet.unit_economics.modal.title') }}</x-ui.dialog.title>
                <x-ui.dialog.description>{{ __('mypolka.cabinet.unit_economics.modal.subtitle') }}</x-ui.dialog.description>
            </x-ui.dialog.header>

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

            <div x-show="loading" class="space-y-4" aria-hidden="true">
                <div class="flex items-center gap-3">
                    <x-ui.skeleton class="size-11 rounded-xl" />
                    <div class="space-y-2">
                        <x-ui.skeleton class="h-4 w-48" />
                        <x-ui.skeleton class="h-3 w-32" />
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @for ($i = 0; $i < 4; $i++)
                        <x-ui.skeleton class="h-20 rounded-xl" />
                    @endfor
                </div>
                <x-ui.skeleton class="h-64 w-full rounded-xl" />
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.skeleton class="h-44 rounded-xl" />
                    <x-ui.skeleton class="h-44 rounded-xl" />
                </div>
            </div>

            <template x-if="product && !error">
                <div class="space-y-5">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div class="flex min-w-0 items-start gap-3">
                            <div class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-xs font-semibold text-brand-600 dark:bg-brand-500/10 dark:text-brand-400"
                                x-text="product.initials"></div>
                            <div class="min-w-0">
                                <p class="truncate text-lg font-semibold text-gray-800 dark:text-white/90" x-text="product.name"></p>
                                <p class="mt-1 flex flex-wrap items-center gap-2 text-xs text-gray-500 dark:text-gray-400">
                                    <span class="inline-flex items-center gap-1.5">
                                        <span class="inline-block size-2 rounded-full" x-bind:class="product.marketplace.dot_class"></span>
                                        <span x-text="product.marketplace.short_label"></span>
                                    </span>
                                    <span class="text-gray-300 dark:text-gray-600">·</span>
                                    <span x-text="product.store"></span>
                                    <span class="text-gray-300 dark:text-gray-600">·</span>
                                    <span x-text="'SKU ' + product.sku"></span>
                                </p>
                            </div>
                        </div>

                        <div class="inline-flex shrink-0 rounded-lg border border-gray-200 bg-gray-50 p-0.5 dark:border-gray-800 dark:bg-white/5">
                            <button type="button" x-on:click="mode = 'period'"
                                x-bind:class="mode === 'period'
                                    ? 'bg-white text-gray-900 shadow-theme-xs dark:bg-gray-900 dark:text-white'
                                    : 'text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200'"
                                class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors">
                                {{ __('mypolka.cabinet.unit_economics.modal.period') }}
                            </button>
                            <button type="button" x-on:click="mode = 'unit'"
                                x-bind:class="mode === 'unit'
                                    ? 'bg-white text-gray-900 shadow-theme-xs dark:bg-gray-900 dark:text-white'
                                    : 'text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200'"
                                class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors">
                                {{ __('mypolka.cabinet.unit_economics.modal.unit') }}
                            </button>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <span class="rounded-full border border-gray-200 px-2.5 py-1 text-xs text-gray-600 dark:border-gray-800 dark:text-gray-300"
                            x-text="product.marketplace.label"></span>
                        <span class="rounded-full border border-gray-200 px-2.5 py-1 text-xs text-gray-600 dark:border-gray-800 dark:text-gray-300"
                            x-text="product.units + ' ' + @js(__('mypolka.cabinet.units.pcs'))"></span>
                        <span class="rounded-full border border-gray-200 px-2.5 py-1 text-xs text-gray-600 dark:border-gray-800 dark:text-gray-300"
                            x-text="product.price + ' · ' + product.period_label"></span>
                    </div>

                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <div class="rounded-xl border border-gray-100 p-3 dark:border-gray-800">
                            <p class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.unit_economics.modal.profit_per_unit') }}</p>
                            <p class="mt-1 text-lg font-semibold text-gray-800 tabular-nums dark:text-white/90"
                                x-text="product.profit_per_unit"></p>
                            <p class="mt-0.5 text-xs text-gray-400 dark:text-gray-500" x-text="product.margin + ' ' + @js(__('mypolka.cabinet.columns.margin'))"></p>
                        </div>
                        <div class="rounded-xl border border-gray-100 p-3 dark:border-gray-800">
                            <p class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.unit_economics.modal.profit_period') }}</p>
                            <p class="mt-1 text-lg font-semibold tabular-nums"
                                x-bind:class="product.profit_tone === 'green'
                                    ? 'text-success-600 dark:text-success-500'
                                    : 'text-error-600 dark:text-error-500'"
                                x-text="product.profit"></p>
                            <p class="mt-0.5 text-xs text-gray-400 dark:text-gray-500" x-text="product.revenue + ' ' + @js(__('mypolka.cabinet.columns.revenue'))"></p>
                        </div>
                        <div class="rounded-xl border border-gray-100 p-3 dark:border-gray-800">
                            <p class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.unit_economics.modal.break_even') }}</p>
                            <p class="mt-1 text-lg font-semibold text-gray-800 tabular-nums dark:text-white/90" x-text="product.break_even_units"></p>
                            <p class="mt-0.5 text-xs text-gray-400 dark:text-gray-500"
                                x-text="@js(__('mypolka.cabinet.unit_economics.modal.reserve', ['units' => '__UNITS__'])).replace('__UNITS__', product.break_even_reserve)"></p>
                        </div>
                        <div class="rounded-xl border border-gray-100 p-3 dark:border-gray-800">
                            <p class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.columns.drr') }}</p>
                            <p class="mt-1 text-lg font-semibold text-gray-800 tabular-nums dark:text-white/90" x-text="product.drr"></p>
                            <p class="mt-0.5 text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.unit_economics.modal.drr_threshold') }}</p>
                        </div>
                    </div>

                    <div class="rounded-xl border border-gray-100 p-4 dark:border-gray-800">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <p class="text-sm font-semibold text-gray-800 dark:text-white/90">
                                    {{ __('mypolka.cabinet.unit_economics.modal.waterfall') }}
                                </p>
                                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                    {{ __('mypolka.cabinet.unit_economics.modal.waterfall_subtitle') }}
                                </p>
                            </div>
                            <div class="flex items-center gap-3 text-[11px] text-gray-500 dark:text-gray-400">
                                <span class="flex items-center gap-1">
                                    <span class="size-2 rounded-full bg-brand-500"></span>
                                    {{ __('mypolka.cabinet.unit_economics.modal.legend_revenue') }}
                                </span>
                                <span class="flex items-center gap-1">
                                    <span class="size-2 rounded-full bg-warning-500"></span>
                                    {{ __('mypolka.cabinet.unit_economics.modal.legend_cost') }}
                                </span>
                                <span class="flex items-center gap-1">
                                    <span class="size-2 rounded-full bg-success-500"></span>
                                    {{ __('mypolka.cabinet.unit_economics.modal.legend_profit') }}
                                </span>
                            </div>
                        </div>

                        <div class="mt-4 overflow-x-auto">
                            <div class="min-w-[560px]">
                                <div class="relative h-60">
                                    <div class="absolute inset-x-0 border-t border-dashed border-gray-200 dark:border-gray-700"
                                        x-bind:style="{ top: activeChart().baseline + '%' }"></div>
                                    <div class="flex h-full items-stretch gap-2">
                                        <template x-for="bar in activeChart().bars" :key="bar.key">
                                            <div class="relative min-w-0 flex-1">
                                                <div class="absolute inset-x-0 rounded-md"
                                                    x-bind:style="{ top: bar.top + '%', height: bar.height + '%', backgroundColor: bar.color }"
                                                    x-bind:title="bar.label + ': ' + bar.display"></div>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                                <div class="mt-2 flex gap-2">
                                    <template x-for="bar in activeChart().bars" :key="'label-' + bar.key">
                                        <div class="min-w-0 flex-1 text-center">
                                            <p class="truncate text-[10px] font-medium text-gray-500 dark:text-gray-400" x-text="bar.label"></p>
                                            <p class="mt-0.5 truncate text-[10px] text-gray-400 tabular-nums dark:text-gray-500" x-text="bar.display"></p>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="grid gap-4 lg:grid-cols-2">
                        <div class="rounded-xl border border-gray-100 p-4 dark:border-gray-800">
                            <p class="text-sm font-semibold text-gray-800 dark:text-white/90">
                                {{ __('mypolka.cabinet.unit_economics.modal.structure') }}
                            </p>
                            <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                {{ __('mypolka.cabinet.unit_economics.modal.structure_subtitle') }}
                            </p>
                            <div class="mt-4 flex items-center gap-4">
                                <div class="relative flex size-24 shrink-0 items-center justify-center rounded-full p-2"
                                    x-bind:style="ringStyle(product.structure)">
                                    <div class="flex size-full items-center justify-center rounded-full bg-white text-[10px] font-semibold text-gray-500 dark:bg-gray-900 dark:text-gray-400">
                                        {{ __('mypolka.cabinet.columns.revenue') }}
                                    </div>
                                </div>
                                <div class="min-w-0 flex-1 space-y-2">
                                    <template x-for="row in product.structure" :key="'structure-' + row.key">
                                        <div class="flex items-center justify-between gap-3 text-xs">
                                            <span class="flex min-w-0 items-center gap-1.5 text-gray-600 dark:text-gray-300">
                                                <span class="size-2 shrink-0 rounded-full" x-bind:style="{ backgroundColor: row.color }"></span>
                                                <span class="truncate" x-text="row.label"></span>
                                            </span>
                                            <span class="flex shrink-0 items-center gap-2">
                                                <span class="text-gray-400" x-text="row.percent_formatted"></span>
                                                <span class="font-medium text-gray-700 tabular-nums dark:text-gray-200"
                                                    x-text="mode === 'unit' ? row.amount_unit : row.amount"></span>
                                            </span>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </div>

                        <div class="rounded-xl border border-gray-100 p-4 dark:border-gray-800">
                            <p class="text-sm font-semibold text-gray-800 dark:text-white/90">
                                {{ __('mypolka.cabinet.unit_economics.modal.scenarios') }}
                            </p>
                            <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                {{ __('mypolka.cabinet.unit_economics.modal.scenarios_subtitle') }}
                            </p>
                            <div class="mt-3 space-y-2">
                                <template x-for="scenario in product.scenarios" :key="scenario.key">
                                    <div class="rounded-lg border px-3 py-2"
                                        x-bind:class="scenario.delta_tone === 'green'
                                            ? 'border-success-200 bg-success-50 dark:border-success-500/30 dark:bg-success-500/10'
                                            : (scenario.delta_tone === 'red'
                                                ? 'border-error-200 bg-error-50 dark:border-error-500/30 dark:bg-error-500/10'
                                                : 'border-gray-200 dark:border-gray-800')">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="text-sm font-medium text-gray-800 dark:text-white/90" x-text="scenario.label"></span>
                                            <span class="flex items-center gap-2">
                                                <span class="text-sm font-semibold text-gray-800 tabular-nums dark:text-white/90"
                                                    x-text="scenario.profit"></span>
                                                <span x-show="scenario.delta" class="text-xs font-medium tabular-nums"
                                                    x-bind:class="scenario.delta_tone === 'green'
                                                        ? 'text-success-600 dark:text-success-500'
                                                        : 'text-error-600 dark:text-error-500'"
                                                    x-text="scenario.delta"></span>
                                            </span>
                                        </div>
                                        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400" x-text="scenario.hint"></p>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>
            </template>
        </x-ui.dialog.content>
    </x-ui.dialog>
</div>
