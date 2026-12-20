@use('Illuminate\Support\Js')
@props(['endpoint', 'skeletonCards' => 4])

<div x-data="cabinetInsights({{ Js::from([
    'endpoint' => $endpoint,
    'labels' => [
        'loadError' => __('mypolka.cabinet.table.load_error'),
        'sessionExpired' => __('mypolka.cabinet.table.session_expired'),
    ],
]) }})" x-init="boot()" x-on:cabinet-filter-changed.window="onFilterChanged()"
    x-on:cabinet-data-changed.window="retry()">
    <div x-show="error" x-cloak class="mb-4">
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

    <div x-show="!error" class="grid grid-cols-1 gap-6 lg:grid-cols-12">
        <div class="lg:col-span-8">
            <div x-show="loading" class="grid grid-cols-1 gap-4 sm:grid-cols-2" aria-hidden="true">
                @for ($i = 0; $i < $skeletonCards; $i++)
                    <div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3">
                        <x-ui.skeleton class="h-3 w-24" />
                        <x-ui.skeleton class="mt-4 h-7 w-28" />
                        <x-ui.skeleton class="mt-4 h-3 w-32" />
                    </div>
                @endfor
            </div>

            <div x-show="!loading" x-cloak
                class="grid grid-cols-1 gap-4 sm:grid-cols-2"
                x-bind:class="cards.length > 4 ? '2xl:grid-cols-3' : ''">
                <template x-for="card in cards" :key="card.key">
                    <div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3">
                        <p class="text-[11px] font-medium tracking-wide text-gray-500 uppercase dark:text-gray-400"
                            x-text="card.label"></p>
                        <p class="mt-3 text-2xl font-semibold tabular-nums"
                            x-bind:class="card.tone === 'green'
                                ? 'text-success-600 dark:text-success-500'
                                : (card.tone === 'red'
                                    ? 'text-error-600 dark:text-error-500'
                                    : (card.tone === 'amber'
                                        ? 'text-warning-600 dark:text-warning-500'
                                        : 'text-gray-800 dark:text-white/90'))"
                            x-text="card.value"></p>
                        <p class="mt-1 text-xs text-gray-400 dark:text-gray-500" x-text="card.hint"></p>
                    </div>
                </template>
            </div>
        </div>

        <div class="lg:col-span-4">
            <div x-show="loading" aria-hidden="true"
                class="flex h-full flex-col rounded-2xl border border-gray-200 bg-white px-5 pt-5 pb-5 sm:px-6 sm:pt-6 dark:border-gray-800 dark:bg-white/3">
                <div class="flex items-start justify-between gap-3">
                    <x-ui.skeleton class="h-5 w-36" />
                    <x-ui.skeleton class="h-4 w-20" />
                </div>
                <div class="flex flex-1 flex-col items-center justify-center gap-5 py-6">
                    <x-ui.skeleton class="size-32 rounded-full" />
                    <div class="w-full space-y-3">
                        @for ($i = 0; $i < 3; $i++)
                            <div class="flex items-center justify-between gap-3">
                                <div class="flex items-center gap-2">
                                    <x-ui.skeleton class="size-2 rounded-full" />
                                    <x-ui.skeleton class="h-3 w-20" />
                                </div>
                                <x-ui.skeleton class="h-3 w-20" />
                            </div>
                        @endfor
                    </div>
                </div>
            </div>

            <div x-show="!loading" x-cloak
                class="flex h-full flex-col rounded-2xl border border-gray-200 bg-white px-5 pt-5 pb-5 sm:px-6 sm:pt-6 dark:border-gray-800 dark:bg-white/3">
                <div class="flex items-start justify-between gap-3">
                    <h3 class="text-lg font-semibold text-gray-800 dark:text-white/90" x-text="donut.title"></h3>
                    <span class="pt-1 text-xs text-gray-500 dark:text-gray-400" x-text="donut.total"></span>
                </div>

                <div x-show="donut.segments.length > 0" class="flex flex-1 flex-col items-center justify-center gap-5 py-4">
                    <div class="relative flex size-32 shrink-0 items-center justify-center rounded-full p-3"
                        x-bind:style="donutStyle(donut.segments)">
                        <div class="flex size-full items-center justify-center rounded-full bg-white dark:bg-gray-800">
                            <span class="max-w-20 text-center text-[10px] leading-tight font-semibold text-gray-700 dark:text-gray-200"
                                x-text="donut.total"></span>
                        </div>
                    </div>

                    <div class="w-full min-w-0 space-y-2.5">
                        <template x-for="segment in donut.segments" :key="segment.key">
                            <div class="flex items-center justify-between gap-3 text-xs">
                                <div class="flex min-w-0 items-center gap-2">
                                    <span class="size-2 shrink-0 rounded-full" x-bind:style="{ backgroundColor: segment.color }"></span>
                                    <span class="truncate text-gray-600 dark:text-gray-300" x-text="segment.label"></span>
                                </div>
                                <div class="flex shrink-0 items-center gap-2">
                                    <span class="text-gray-500 dark:text-gray-400" x-text="segment.percent_formatted"></span>
                                    <span class="font-medium tabular-nums text-gray-700 dark:text-gray-200" x-text="segment.value"></span>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                <div x-show="donut.segments.length === 0"
                    class="flex flex-1 items-center justify-center py-8 text-center text-sm text-gray-500 dark:text-gray-400">
                    {{ __('mypolka.cabinet.insights.no_data') }}
                </div>
            </div>
        </div>
    </div>
</div>
