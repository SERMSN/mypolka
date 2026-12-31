@use('App\Support\Cabinet\CabinetTable')
@use('App\Support\Ui\ButtonVariants')
@use('Illuminate\Support\Js')

@props([
    'endpoint',
    'allowedSorts' => [],
    'filterKeys' => [],
    'allowedFilters' => [],
    'defaultSort' => '',
    'defaultDir' => 'asc',
    'skeletonColumns' => 6,
    'searchPlaceholder' => null,
    'emptyText' => '',
    'emptyIcon' => 'box',
])

@php
    $searchPlaceholder ??= __('mypolka.cabinet.table.search_placeholder');

    $tableConfig = [
        'endpoint' => $endpoint,
        'allowedSorts' => $allowedSorts,
        'filterKeys' => $filterKeys,
        'allowedFilters' => empty($allowedFilters) ? (object) [] : $allowedFilters,
        'defaultSort' => $defaultSort,
        'defaultDir' => $defaultDir,
        'defaultPerPage' => CabinetTable::DEFAULT_PER_PAGE,
        'perPageOptions' => CabinetTable::PER_PAGE_OPTIONS,
        'labels' => [
            'previous' => __('mypolka.pagination.previous'),
            'next' => __('mypolka.pagination.next'),
            'goToPage' => __('mypolka.pagination.go_to_page'),
            'loadError' => __('mypolka.cabinet.table.load_error'),
            'sessionExpired' => __('mypolka.cabinet.table.session_expired'),
            'locked' => __('mypolka.cabinet.table.locked_products'),
        ],
        'classes' => [
            'link' => ButtonVariants::classes('outline', 'icon'),
            'active' => ButtonVariants::classes('default', 'icon'),
            'disabled' => ButtonVariants::classes('outline', 'icon', 'pointer-events-none cursor-not-allowed opacity-50'),
        ],
    ];
@endphp

<div x-data="cabinetTable({{ Js::from($tableConfig) }})" x-init="boot()"
    x-on:popstate.window="readUrl(); fetchItems('none')"
    x-on:cabinet-filter-changed.window="onCabinetFilterChanged()"
    x-on:cabinet-data-changed.window="retry()"
    class="relative overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3">
    <div class="flex flex-col gap-3 px-5 pt-5 pb-4 sm:px-6 lg:flex-row lg:items-center">
        <div class="relative w-full lg:max-w-xs">
            <x-svg.search class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-gray-400" />
            <input type="search" maxlength="100" autocomplete="off"
                x-bind:value="search"
                x-on:input.debounce.350ms="setSearch($event.target.value)"
                x-on:keydown.enter.prevent="setSearch($event.target.value)"
                placeholder="{{ $searchPlaceholder }}"
                aria-label="{{ $searchPlaceholder }}"
                class="h-10 w-full rounded-lg border border-gray-300 bg-white py-2 ps-9 pe-3 text-sm text-gray-700 placeholder:text-gray-400 focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:focus:border-brand-500/40">
        </div>

        <div class="flex flex-1 flex-wrap items-center gap-2 lg:justify-end">
            {{ $filters ?? '' }}

            <x-ui.button type="button" variant="ghost" size="sm" x-show="hasActiveFilters()" x-cloak
                x-on:click="resetFilters()">
                {{ __('mypolka.cabinet.table.reset') }}
            </x-ui.button>
        </div>
    </div>

    <div x-show="loading" aria-hidden="true"
        class="absolute inset-x-0 top-0 h-0.5 overflow-hidden bg-brand-100 dark:bg-brand-500/20">
        <div class="h-full w-1/3 animate-pulse rounded-full bg-brand-500"></div>
    </div>

    <span class="sr-only" role="status" x-show="loading">{{ __('mypolka.cabinet.table.loading') }}</span>

    <div x-show="error" x-cloak class="px-5 pb-4 sm:px-6">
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

    <div class="max-w-full overflow-x-auto">
        <table class="min-w-full" x-bind:aria-busy="loading ? 'true' : 'false'">
            <thead class="border-y border-gray-100 bg-gray-50/60 dark:border-gray-800 dark:bg-white/[0.02]">
                {{ $head }}
            </thead>

            <tbody x-show="loading && rows.length === 0" class="divide-y divide-gray-100 dark:divide-gray-800" aria-hidden="true">
                @for ($row = 0; $row < 8; $row++)
                    <tr>
                        <td class="px-4 py-4">
                            <x-ui.skeleton class="h-4 w-32" />
                            <x-ui.skeleton class="mt-2 h-3 w-20" />
                        </td>
                        @for ($column = 1; $column < $skeletonColumns; $column++)
                            <td class="px-4 py-4">
                                <x-ui.skeleton class="h-4 {{ $column % 2 === 0 ? 'w-20' : 'w-16' }}" />
                            </td>
                        @endfor
                    </tr>
                @endfor
            </tbody>

            <tbody x-show="rows.length > 0" x-cloak
                class="divide-y divide-gray-100 transition-opacity dark:divide-gray-800"
                x-bind:class="loading ? 'opacity-60' : 'opacity-100'">
                {{ $rows }}
            </tbody>

            <tbody x-show="!loading && rows.length === 0 && !error" x-cloak>
                <tr>
                    <td colspan="{{ $skeletonColumns }}" class="px-6 py-14 text-center">
                        <div class="flex flex-col items-center justify-center">
                            <div class="flex size-12 items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                                <x-dynamic-component :component="'svg.'.$emptyIcon" class="size-6" />
                            </div>
                            <p class="mt-4 text-sm font-medium text-gray-800 dark:text-white/90">{{ $emptyText }}</p>
                        </div>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <div x-show="(meta.locked_count || 0) > 0" x-cloak
        class="border-t border-gray-100 px-5 py-4 sm:px-6 dark:border-gray-800">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-sm font-medium text-gray-700 dark:text-gray-300"
                x-text="labels.locked.replace(':allowed', meta.allowed_count || 0).replace(':total', meta.total_products || 0).replace(':locked', meta.locked_count || 0)">
            </p>
            <x-ui.button as="a" :href="route('plans.index')" variant="outline" size="sm">
                {{ __('mypolka.subscription.limit.action') }}
            </x-ui.button>
        </div>
        <div class="mt-4 space-y-2 pointer-events-none select-none blur-sm" aria-hidden="true">
            <template x-for="row in 3" :key="row">
                <div class="flex items-center gap-4 py-2">
                    <div class="size-9 shrink-0 rounded-lg bg-gray-200 dark:bg-gray-800"></div>
                    <div class="h-3 w-1/3 rounded bg-gray-200 dark:bg-gray-800"></div>
                    <div class="ms-auto h-3 w-20 rounded bg-gray-200 dark:bg-gray-800"></div>
                </div>
            </template>
        </div>
    </div>

    <div x-show="!error && meta.total > 0" x-cloak
        class="flex flex-col gap-3 border-t border-gray-100 px-5 py-4 transition-opacity sm:flex-row sm:items-center sm:justify-between sm:px-6 dark:border-gray-800"
        x-bind:class="loading ? 'opacity-60' : 'opacity-100'">
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
            <p class="text-sm text-gray-500 dark:text-gray-400" x-text="meta.summary"></p>

            <label class="inline-flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
                <span>{{ __('mypolka.cabinet.table.per_page') }}</span>
                <span class="relative">
                    <select name="per_page" x-model.number="perPage" x-on:change="setPerPage($event.target.value)"
                        aria-label="{{ __('mypolka.cabinet.table.per_page') }}"
                        class="h-9 appearance-none rounded-lg border border-gray-300 bg-white py-2 ps-3 pe-8 text-sm font-medium text-gray-700 shadow-theme-xs transition-colors focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:focus:border-brand-500/40">
                        @foreach (CabinetTable::PER_PAGE_OPTIONS as $option)
                            <option value="{{ $option }}">{{ $option }}</option>
                        @endforeach
                    </select>
                    <x-svg.chevron-down class="pointer-events-none absolute end-2.5 top-1/2 size-4 -translate-y-1/2 text-gray-500 dark:text-gray-400" />
                </span>
            </label>
        </div>

        <x-ui.pagination x-show="meta.last_page > 1" :label="__('mypolka.pagination.label')" class="mx-0 w-auto justify-start">
            <x-ui.pagination.content class="gap-1.5">
                <li data-slot="pagination-item">
                    <button type="button" x-bind:class="meta.has_previous ? classes.link : classes.disabled"
                        x-bind:disabled="!meta.has_previous" x-bind:aria-label="labels.previous"
                        x-on:click="goToPage(page - 1)">
                        <x-svg.chevron-left class="size-4 rtl:rotate-180" />
                    </button>
                </li>

                <template x-for="item in meta.pages" :key="String(item)">
                    <li data-slot="pagination-item">
                        <span x-show="item === '...'" class="flex size-10 items-center justify-center text-gray-400 dark:text-gray-500">&hellip;</span>
                        <button type="button" x-show="item !== '...'"
                            x-bind:class="item === page ? classes.active : classes.link"
                            x-bind:aria-label="labels.goToPage.replace(':page', String(item))"
                            x-bind:aria-current="item === page ? 'page' : null"
                            x-on:click="goToPage(item)" x-text="item"></button>
                    </li>
                </template>

                <li data-slot="pagination-item">
                    <button type="button" x-bind:class="meta.has_next ? classes.link : classes.disabled"
                        x-bind:disabled="!meta.has_next" x-bind:aria-label="labels.next"
                        x-on:click="goToPage(page + 1)">
                        <x-svg.chevron-right class="size-4 rtl:rotate-180" />
                    </button>
                </li>
            </x-ui.pagination.content>
        </x-ui.pagination>
    </div>
</div>
