@use('Illuminate\Support\Js')

@php
    $dialogConfig = [
        'endpoint' => route('api.cabinet.stocks.history', ['listing' => '__ID__']),
        'labels' => [
            'loadError' => __('mypolka.cabinet.table.load_error'),
            'sessionExpired' => __('mypolka.cabinet.table.session_expired'),
        ],
    ];
@endphp

<div x-data="stockHistoryDialog({{ Js::from($dialogConfig) }})">
    <x-ui.dialog @open-stock-history.window="load($event.detail); show()">
        <x-ui.dialog.content class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
            <x-ui.dialog.header>
                <x-ui.dialog.title>{{ __('mypolka.cabinet.stocks.history.title') }}</x-ui.dialog.title>
                <x-ui.dialog.description>{{ __('mypolka.cabinet.stocks.history.subtitle') }}</x-ui.dialog.description>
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
                        <x-ui.skeleton class="h-16 rounded-xl" />
                    @endfor
                </div>
                <x-ui.skeleton class="h-32 w-full rounded-xl" />
                <x-ui.skeleton class="h-24 w-full rounded-xl" />
            </div>

            <template x-if="history && !error">
                <div class="space-y-5">
                    <div class="flex items-start gap-3">
                        <span class="mt-0.5 inline-block size-2.5 shrink-0 rounded-full"
                            x-bind:class="history.marketplace.dot_class"></span>
                        <div class="min-w-0">
                            <p class="text-base font-semibold text-gray-800 dark:text-white/90" x-text="history.name"></p>
                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                <span x-text="history.store"></span>
                                <span class="text-gray-300 dark:text-gray-600">·</span>
                                <span x-text="history.warehouse.name"></span>
                                <span class="text-gray-300 dark:text-gray-600">·</span>
                                <span x-text="history.scheme"></span>
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-end gap-3">
                        <p class="text-3xl font-semibold text-gray-800 tabular-nums dark:text-white/90"
                            x-text="history.available"></p>
                        <span class="mb-1 inline-flex items-center rounded-lg bg-sky-50 px-2 py-0.5 text-xs font-medium text-sky-600 dark:bg-sky-500/15 dark:text-sky-500">
                            {{ __('mypolka.cabinet.stocks.history.in_transit') }}:
                            <span x-text="history.in_transit"></span>
                        </span>
                    </div>

                    <dl class="grid grid-cols-2 gap-x-4 gap-y-3 rounded-xl border border-gray-100 p-4 text-sm sm:grid-cols-4 dark:border-gray-800">
                        <div>
                            <dt class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.stocks.history.available') }}</dt>
                            <dd class="mt-1 font-semibold text-gray-700 tabular-nums dark:text-gray-300" x-text="history.available"></dd>
                        </div>
                        <div>
                            <dt class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.stocks.history.in_transit') }}</dt>
                            <dd class="mt-1 font-semibold text-gray-700 tabular-nums dark:text-gray-300" x-text="history.in_transit"></dd>
                        </div>
                        <div>
                            <dt class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.stocks.history.min') }}</dt>
                            <dd class="mt-1 font-semibold text-gray-700 tabular-nums dark:text-gray-300" x-text="history.min_available"></dd>
                        </div>
                        <div>
                            <dt class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.stocks.history.max') }}</dt>
                            <dd class="mt-1 font-semibold text-gray-700 tabular-nums dark:text-gray-300" x-text="history.max_available"></dd>
                        </div>
                    </dl>

                    <div class="rounded-xl border border-gray-100 p-4 dark:border-gray-800">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="text-sm font-medium text-gray-700 dark:text-gray-300">
                                {{ __('mypolka.cabinet.stocks.history.chart') }}
                            </p>
                            <p class="text-xs text-gray-400 dark:text-gray-500">
                                <span>{{ __('mypolka.cabinet.stocks.history.updated') }}:</span>
                                <span x-text="history.updated || '—'"></span>
                            </p>
                        </div>
                        <svg viewBox="0 0 520 110" class="mt-3 h-32 w-full text-brand-500" aria-hidden="true">
                            <path x-bind:d="history.chart.area" fill="currentColor" fill-opacity="0.12"></path>
                            <path x-bind:d="history.chart.line" fill="none" stroke="currentColor" stroke-width="2"
                                vector-effect="non-scaling-stroke"></path>
                        </svg>
                    </div>

                    <div>
                        <p class="text-sm font-medium text-gray-700 dark:text-gray-300">
                            {{ __('mypolka.cabinet.stocks.history.latest') }}
                        </p>
                        <p x-show="history.history.length === 0"
                            class="mt-3 rounded-xl border border-dashed border-gray-200 px-4 py-6 text-center text-sm text-gray-400 dark:border-gray-800 dark:text-gray-500">
                            {{ __('mypolka.cabinet.stocks.history.no_data') }}
                        </p>
                        <div x-show="history.history.length > 0"
                            class="mt-2 max-h-48 divide-y divide-gray-100 overflow-y-auto rounded-xl border border-gray-100 dark:divide-gray-800 dark:border-gray-800">
                            <template x-for="point in history.history" :key="point.date_iso">
                                <div class="flex items-center justify-between gap-3 px-3 py-2 text-sm">
                                    <span class="text-gray-500 dark:text-gray-400" x-text="point.date"></span>
                                    <span class="text-right">
                                        <span class="font-semibold text-gray-800 tabular-nums dark:text-gray-200" x-text="point.available"></span>
                                        <span class="ms-2 text-xs text-gray-400 dark:text-gray-500" x-text="'· ' + point.in_transit"></span>
                                    </span>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>
            </template>
        </x-ui.dialog.content>
    </x-ui.dialog>
</div>
