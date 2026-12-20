@use('Illuminate\Support\Js')

<div x-data="cabinetSummary({{ Js::from([
    'endpoint' => route('api.cabinet.unit-economics.insights'),
    'labels' => [
        'loadError' => __('mypolka.cabinet.table.load_error'),
        'sessionExpired' => __('mypolka.cabinet.table.session_expired'),
    ],
]) }})" x-init="boot()" x-on:cabinet-filter-changed.window="onFilterChanged()"
    x-on:cabinet-data-changed.window="refresh()" class="space-y-6">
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

    <div x-show="!error" class="space-y-6">
        <div x-show="loading" class="space-y-6" aria-hidden="true">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5">
                @for ($i = 0; $i < 5; $i++)
                    <div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3">
                        <x-ui.skeleton class="h-3 w-24" />
                        <x-ui.skeleton class="mt-4 h-7 w-28" />
                        <x-ui.skeleton class="mt-4 h-3 w-32" />
                    </div>
                @endfor
            </div>
            <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
                <div class="rounded-2xl border border-gray-200 bg-white p-5 sm:p-6 xl:col-span-2 dark:border-gray-800 dark:bg-white/3">
                    <x-ui.skeleton class="h-5 w-48" />
                    <x-ui.skeleton class="mt-2 h-4 w-64" />
                    <x-ui.skeleton class="mt-8 h-2.5 w-full rounded-full" />
                    <div class="mt-6 grid gap-4 sm:grid-cols-2">
                        @for ($i = 0; $i < 6; $i++)
                            <x-ui.skeleton class="h-4 w-full" />
                        @endfor
                    </div>
                </div>
                <div class="rounded-2xl border border-gray-200 bg-white p-5 sm:p-6 dark:border-gray-800 dark:bg-white/3">
                    <x-ui.skeleton class="h-5 w-36" />
                    <x-ui.skeleton class="mt-2 h-4 w-48" />
                    <div class="mt-6 space-y-4">
                        @for ($i = 0; $i < 3; $i++)
                            <x-ui.skeleton class="h-12 w-full" />
                        @endfor
                    </div>
                </div>
            </div>
        </div>

        <div x-show="!loading" x-cloak class="space-y-6">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5">
                <template x-for="card in cards" :key="card.key">
                    <div class="rounded-2xl border p-5"
                        x-bind:class="card.key === 'profit'
                            ? 'border-brand-200 bg-brand-25/60 dark:border-brand-500/30 dark:bg-brand-500/10'
                            : 'border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3'">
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

            <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
                <section class="rounded-2xl border border-gray-200 bg-white p-5 sm:p-6 xl:col-span-2 dark:border-gray-800 dark:bg-white/3">
                    <div class="flex flex-col gap-1 sm:flex-row sm:items-start sm:justify-between">
                        <div>
                            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                                {{ __('mypolka.cabinet.unit_economics.composition.title') }}
                            </h2>
                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400" x-text="data.composition_subtitle"></p>
                        </div>
                        <p class="text-lg font-semibold text-gray-800 tabular-nums dark:text-white/90"
                            x-text="data.revenue_formatted"></p>
                    </div>

                    <div class="mt-6 flex h-2.5 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800"
                        role="img" aria-label="{{ __('mypolka.cabinet.unit_economics.composition.title') }}">
                        <template x-for="row in (data.structure || [])" :key="row.key">
                            <div x-bind:style="{ width: row.width + '%', backgroundColor: row.color }"
                                x-bind:title="row.label + ' · ' + row.amount"></div>
                        </template>
                    </div>

                    <div class="mt-6 grid gap-x-8 gap-y-3 sm:grid-cols-2">
                        <template x-for="row in (data.structure || [])" :key="row.key">
                            <div class="flex items-center justify-between gap-3 text-sm">
                                <span class="flex min-w-0 items-center gap-2 text-gray-600 dark:text-gray-300">
                                    <span class="size-2 shrink-0 rounded-full" x-bind:style="{ backgroundColor: row.color }"></span>
                                    <span class="truncate" x-text="row.label"></span>
                                </span>
                                <span class="flex shrink-0 items-center gap-3">
                                    <span class="text-xs text-gray-400 dark:text-gray-500" x-text="row.percent_formatted"></span>
                                    <span class="font-medium text-gray-700 tabular-nums dark:text-gray-200" x-text="row.amount"></span>
                                </span>
                            </div>
                        </template>
                    </div>

                    <div class="mt-6 flex items-center justify-between border-t border-gray-100 pt-4 dark:border-gray-800">
                        <span class="text-sm text-gray-500 dark:text-gray-400">
                            {{ __('mypolka.cabinet.unit_economics.composition.profit') }}
                        </span>
                        <span class="text-base font-semibold tabular-nums"
                            x-bind:class="data.profit_tone === 'green'
                                ? 'text-success-600 dark:text-success-500'
                                : 'text-error-600 dark:text-error-500'"
                            x-text="data.profit_formatted"></span>
                    </div>
                </section>

                <aside class="rounded-2xl border border-gray-200 bg-white p-5 sm:p-6 dark:border-gray-800 dark:bg-white/3">
                    <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                        {{ __('mypolka.cabinet.unit_economics.potential.title') }}
                    </h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        {{ __('mypolka.cabinet.unit_economics.potential.subtitle') }}
                    </p>

                    <div class="mt-5 space-y-3">
                        <template x-for="row in (data.potential || [])" :key="row.key">
                            <div class="flex items-start justify-between gap-3 rounded-xl border border-gray-100 p-3.5 dark:border-gray-800">
                                <div class="min-w-0">
                                    <p class="text-sm font-medium text-gray-800 dark:text-white/90" x-text="row.label"></p>
                                    <p class="mt-1 text-xs leading-5 text-gray-500 dark:text-gray-400" x-text="row.hint"></p>
                                </div>
                                <span class="shrink-0 text-sm font-semibold text-success-600 tabular-nums dark:text-success-500"
                                    x-text="row.delta"></span>
                            </div>
                        </template>
                        <p x-show="(data.potential || []).length === 0"
                            class="rounded-xl border border-dashed border-gray-200 px-4 py-6 text-center text-sm text-gray-400 dark:border-gray-800 dark:text-gray-500">
                            {{ __('mypolka.cabinet.unit_economics.potential.empty') }}
                        </p>
                    </div>

                    <p class="mt-5 text-xs text-gray-400 dark:text-gray-500">
                        {{ __('mypolka.cabinet.unit_economics.potential.note') }}
                    </p>
                </aside>
            </div>
        </div>
    </div>
</div>
