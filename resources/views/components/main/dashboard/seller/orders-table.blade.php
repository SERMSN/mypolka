@use('App\Support\Ui\ButtonVariants')
@use('Illuminate\Support\Js')
@props(['showHeading' => true])
@php
    $statusOptions = collect(\App\Models\Order::STATUSES)
        ->map(fn ($labelKey, $key) => ['key' => $key, 'label' => __($labelKey)])
        ->values();

    $marketplaceOptions = collect(config('marketplaces'))
        ->map(fn ($marketplace, $key) => [
            'key' => $key,
            'label' => __($marketplace['label']),
            'dot' => $marketplace['dot_class'],
        ])
        ->values();

    $perPageOptions = \App\Models\Order::PER_PAGE_OPTIONS;

    $tableConfig = [
        'endpoint' => route('api.orders'),
        'allowedSorts' => ['date', 'number', 'marketplace', 'total', 'status'],
        'statuses' => array_keys(\App\Models\Order::STATUSES),
        'marketplaces' => array_keys(config('marketplaces')),
        'perPageOptions' => $perPageOptions,
        'defaultPerPage' => \App\Models\Order::DEFAULT_PER_PAGE,
        'classes' => [
            'link' => ButtonVariants::classes('outline', 'icon'),
            'active' => ButtonVariants::classes('default', 'icon'),
            'disabled' => ButtonVariants::classes('outline', 'icon', 'pointer-events-none cursor-not-allowed opacity-50'),
        ],
        'labels' => [
            'previous' => __('mypolka.pagination.previous'),
            'next' => __('mypolka.pagination.next'),
            'goToPage' => __('mypolka.pagination.go_to_page'),
            'loadError' => __('mypolka.dashboard.orders.loadError'),
            'sessionExpired' => __('mypolka.dashboard.orders.sessionExpired'),
        ],
    ];

    $headers = [
        ['key' => 'number', 'label' => __('mypolka.dashboard.orders.columns.order')],
        ['key' => 'date', 'label' => __('mypolka.dashboard.orders.columns.date')],
        ['key' => 'marketplace', 'label' => __('mypolka.dashboard.orders.columns.marketplace')],
        ['key' => null, 'label' => __('mypolka.dashboard.orders.columns.product')],
        ['key' => null, 'label' => __('mypolka.dashboard.orders.columns.items')],
        ['key' => 'total', 'label' => __('mypolka.dashboard.orders.columns.total')],
        ['key' => 'status', 'label' => __('mypolka.dashboard.orders.columns.status')],
    ];

    $headClass = 'px-4 py-3 text-start text-xs font-medium tracking-wide text-gray-500 uppercase dark:text-gray-400';
@endphp

<div x-data="ordersTable({{ Js::from($tableConfig) }})" x-init="boot()"
    x-on:popstate.window="readUrl(); fetchOrders('none')"
    class="overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3">
    <div class="flex flex-col gap-4 px-5 pt-5 pb-4 sm:px-6">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            @if ($showHeading)
                <div>
                    <h3 class="text-lg font-semibold text-gray-800 dark:text-white/90">
                        {{ __('mypolka.dashboard.orders.title') }}
                    </h3>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        {{ __('mypolka.dashboard.orders.subtitle') }}
                    </p>
                </div>
            @endif

            <div class="flex flex-wrap items-center gap-2 {{ $showHeading ? '' : 'sm:ms-auto' }}">
                <x-ui.dropdown-menu>
                    <x-ui.dropdown-menu.trigger as-child>
                        <x-ui.button variant="outline" size="sm" class="gap-2">
                            <span x-show="status" x-cloak class="size-1.5 rounded-full bg-brand-500"></span>
                            {{ __('mypolka.dashboard.orders.filters.status') }}
                            <x-svg.chevron-down class="size-4" />
                        </x-ui.button>
                    </x-ui.dropdown-menu.trigger>

                    <x-ui.dropdown-menu.content class="w-56 p-2">
                        <div x-on:click="setFilter('status', '')">
                            <x-ui.dropdown-menu.item class="p-0">
                                <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                    <span class="flex-1">{{ __('mypolka.dashboard.orders.filters.all_statuses') }}</span>
                                    <x-svg.check x-show="status === ''" x-cloak class="size-4 text-brand-500 dark:text-brand-400" />
                                </span>
                            </x-ui.dropdown-menu.item>
                        </div>

                        @foreach ($statusOptions as $option)
                            <div x-on:click="setFilter('status', '{{ $option['key'] }}')">
                                <x-ui.dropdown-menu.item class="p-0">
                                    <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                        <span class="flex-1">{{ $option['label'] }}</span>
                                        <x-svg.check x-show="status === '{{ $option['key'] }}'" x-cloak
                                            class="size-4 text-brand-500 dark:text-brand-400" />
                                    </span>
                                </x-ui.dropdown-menu.item>
                            </div>
                        @endforeach
                    </x-ui.dropdown-menu.content>
                </x-ui.dropdown-menu>

                <x-ui.dropdown-menu>
                    <x-ui.dropdown-menu.trigger as-child>
                        <x-ui.button variant="outline" size="sm" class="gap-2">
                            <span x-show="marketplace" x-cloak class="size-1.5 rounded-full bg-brand-500"></span>
                            {{ __('mypolka.dashboard.orders.filters.marketplace') }}
                            <x-svg.chevron-down class="size-4" />
                        </x-ui.button>
                    </x-ui.dropdown-menu.trigger>

                    <x-ui.dropdown-menu.content class="w-60 p-2">
                        <div x-on:click="setFilter('marketplace', '')">
                            <x-ui.dropdown-menu.item class="p-0">
                                <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                    <span class="flex-1">{{ __('mypolka.dashboard.orders.filters.all_marketplaces') }}</span>
                                    <x-svg.check x-show="marketplace === ''" x-cloak class="size-4 text-brand-500 dark:text-brand-400" />
                                </span>
                            </x-ui.dropdown-menu.item>
                        </div>

                        @foreach ($marketplaceOptions as $option)
                            <div x-on:click="setFilter('marketplace', '{{ $option['key'] }}')">
                                <x-ui.dropdown-menu.item class="p-0">
                                    <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                        <span class="size-2 shrink-0 rounded-full {{ $option['dot'] }}"></span>
                                        <span class="flex-1">{{ $option['label'] }}</span>
                                        <x-svg.check x-show="marketplace === '{{ $option['key'] }}'" x-cloak
                                            class="size-4 text-brand-500 dark:text-brand-400" />
                                    </span>
                                </x-ui.dropdown-menu.item>
                            </div>
                        @endforeach
                    </x-ui.dropdown-menu.content>
                </x-ui.dropdown-menu>

                <x-ui.button type="button" variant="ghost" size="sm" x-show="status || marketplace" x-cloak
                    x-on:click="resetFilters()">
                    {{ __('mypolka.dashboard.orders.filters.reset') }}
                </x-ui.button>

                <label class="inline-flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
                    <span class="hidden sm:inline">{{ __('mypolka.dashboard.orders.per_page') }}</span>
                    <span class="relative">
                        <select name="per_page" x-model.number="perPage" x-on:change="setPerPage($event.target.value)"
                            aria-label="{{ __('mypolka.dashboard.orders.per_page') }}"
                            class="h-9 appearance-none rounded-lg border border-gray-300 bg-white py-2 ps-3.5 pe-8 text-sm font-medium text-gray-700 shadow-theme-xs transition-colors focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:focus:border-brand-500/40">
                            @foreach ($perPageOptions as $option)
                                <option value="{{ $option }}">{{ $option }}</option>
                            @endforeach
                        </select>
                        <x-svg.chevron-down class="pointer-events-none absolute end-2.5 top-1/2 size-4 -translate-y-1/2 text-gray-500 dark:text-gray-400" />
                    </span>
                </label>
            </div>
        </div>

        <div x-show="status || marketplace" x-cloak class="flex flex-wrap items-center gap-2">
            @foreach ($statusOptions as $option)
                <x-ui.badge x-show="status === '{{ $option['key'] }}'" x-cloak color="gray" size="lg" class="gap-2">
                    {{ __('mypolka.dashboard.orders.filters.status') }}:
                    <span class="font-semibold">{{ $option['label'] }}</span>
                    <button type="button" class="inline-flex size-5 items-center justify-center rounded-full hover:bg-gray-200 dark:hover:bg-white/10"
                        x-on:click="setFilter('status', '')" aria-label="{{ __('mypolka.dashboard.orders.filters.remove') }}">
                        <x-svg.x class="size-3.5" />
                    </button>
                </x-ui.badge>
            @endforeach

            @foreach ($marketplaceOptions as $option)
                <x-ui.badge x-show="marketplace === '{{ $option['key'] }}'" x-cloak color="gray" size="lg" class="gap-2">
                    <span class="size-2 shrink-0 rounded-full {{ $option['dot'] }}"></span>
                    {{ __('mypolka.dashboard.orders.filters.marketplace') }}:
                    <span class="font-semibold">{{ $option['label'] }}</span>
                    <button type="button" class="inline-flex size-5 items-center justify-center rounded-full hover:bg-gray-200 dark:hover:bg-white/10"
                        x-on:click="setFilter('marketplace', '')" aria-label="{{ __('mypolka.dashboard.orders.filters.remove') }}">
                        <x-svg.x class="size-3.5" />
                    </button>
                </x-ui.badge>
            @endforeach
        </div>
    </div>

    <span class="sr-only" role="status" x-show="loading">{{ __('mypolka.dashboard.orders.loading') }}</span>

    <div x-show="error" x-cloak class="px-5 pb-4 sm:px-6">
        <x-ui.alert variant="destructive" class="p-4">
            <x-svg.octagon-alert class="size-5" />
            <x-ui.alert.description>
                <span x-text="error"></span>
                <x-ui.button type="button" variant="link" size="xs" class="ms-2 align-baseline" x-on:click="retry()">
                    {{ __('mypolka.dashboard.orders.retry') }}
                </x-ui.button>
            </x-ui.alert.description>
        </x-ui.alert>
    </div>

    <div class="max-w-full overflow-x-auto">
        <table class="min-w-full" x-bind:aria-busy="loading ? 'true' : 'false'">
            <thead class="border-y border-gray-100 bg-gray-50/60 dark:border-gray-800 dark:bg-white/[0.02]">
                <tr>
                    @foreach ($headers as $header)
                        <th scope="col" class="{{ $headClass }} whitespace-nowrap"
                            @if ($header['key']) x-bind:aria-sort="sort === '{{ $header['key'] }}' ? (dir === 'asc' ? 'ascending' : 'descending') : null" @endif>
                            @if ($header['key'])
                                <button type="button"
                                    class="inline-flex items-center gap-1.5 transition-colors hover:text-brand-500 dark:hover:text-brand-400"
                                    x-on:click="setSort('{{ $header['key'] }}')"
                                    aria-label="{{ __('mypolka.dashboard.orders.sort', ['column' => $header['label']]) }}">
                                    {{ $header['label'] }}
                                    <x-svg.arrow-up x-show="sort === '{{ $header['key'] }}' && dir === 'asc'" x-cloak class="size-3.5" />
                                    <x-svg.arrow-down x-show="sort === '{{ $header['key'] }}' && dir === 'desc'" x-cloak class="size-3.5" />
                                </button>
                            @else
                                <span>{{ $header['label'] }}</span>
                            @endif
                        </th>
                    @endforeach
                </tr>
            </thead>

            <tbody x-show="loading" class="divide-y divide-gray-100 dark:divide-gray-800" aria-hidden="true">
                @for ($row = 0; $row < 8; $row++)
                    <tr>
                        <td class="px-4 py-4 text-start">
                            <div class="h-4 w-24 animate-pulse rounded bg-gray-100 dark:bg-gray-800"></div>
                            <div class="mt-2 h-3 w-28 animate-pulse rounded bg-gray-100 dark:bg-gray-800"></div>
                        </td>
                        <td class="px-4 py-4 text-start">
                            <div class="h-4 w-24 animate-pulse rounded bg-gray-100 dark:bg-gray-800"></div>
                        </td>
                        <td class="px-4 py-4 text-start">
                            <div class="h-4 w-24 animate-pulse rounded bg-gray-100 dark:bg-gray-800"></div>
                        </td>
                        <td class="px-4 py-4 text-start">
                            <div class="h-4 w-36 animate-pulse rounded bg-gray-100 dark:bg-gray-800"></div>
                        </td>
                        <td class="px-4 py-4 text-start">
                            <div class="h-4 w-8 animate-pulse rounded bg-gray-100 dark:bg-gray-800"></div>
                        </td>
                        <td class="px-4 py-4 text-start">
                            <div class="h-4 w-20 animate-pulse rounded bg-gray-100 dark:bg-gray-800"></div>
                        </td>
                        <td class="px-4 py-4 text-start">
                            <div class="h-6 w-20 animate-pulse rounded-lg bg-gray-100 dark:bg-gray-800"></div>
                        </td>
                    </tr>
                @endfor
            </tbody>

            <tbody x-show="!loading" x-cloak class="divide-y divide-gray-100 dark:divide-gray-800">
                <template x-for="order in orders" :key="order.id">
                    <tr class="transition-colors hover:bg-gray-50/70 dark:hover:bg-white/[0.02]">
                        <td class="px-4 py-4 text-start">
                            <p class="text-sm font-medium whitespace-nowrap text-gray-800 dark:text-white/90" x-text="order.number"></p>
                            <p class="mt-0.5 text-xs whitespace-nowrap text-gray-500 dark:text-gray-400"
                                x-show="order.customer" x-text="order.customer"></p>
                        </td>
                        <td class="px-4 py-4 text-start text-sm whitespace-nowrap text-gray-500 dark:text-gray-400"
                            x-text="order.date"></td>
                        <td class="px-4 py-4 text-start text-sm whitespace-nowrap text-gray-500 dark:text-gray-400">
                            <span class="inline-flex items-center gap-2">
                                <span class="size-2 shrink-0 rounded-full" :class="order.marketplace.dot_class"></span>
                                <span x-text="order.marketplace.label"></span>
                            </span>
                        </td>
                        <td class="px-4 py-4 text-start">
                            <p class="text-sm text-gray-800 dark:text-white/90" x-show="order.product" x-text="order.product"></p>
                            <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400" x-show="order.more" x-text="order.more"></p>
                            <span class="text-sm text-gray-400" x-show="!order.product">&mdash;</span>
                        </td>
                        <td class="px-4 py-4 text-start text-sm text-gray-500 dark:text-gray-400" x-text="order.items_count"></td>
                        <td class="px-4 py-4 text-start text-sm font-medium whitespace-nowrap text-gray-800 dark:text-white/90"
                            x-text="order.total"></td>
                        <td class="px-4 py-4 text-start">
                            <span data-slot="badge" :class="order.status.badge_class" x-text="order.status.label"></span>
                        </td>
                    </tr>
                </template>

                <tr x-show="orders.length === 0 && !error">
                    <td colspan="7" class="px-6 py-14 text-center">
                        <div class="flex flex-col items-center justify-center">
                            <div class="flex size-12 items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                                <x-svg.box class="size-6" />
                            </div>
                            <p class="mt-4 text-sm font-medium text-gray-800 dark:text-white/90">
                                {{ __('mypolka.dashboard.orders.emptyTitle') }}
                            </p>
                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                {{ __('mypolka.dashboard.orders.emptyText') }}
                            </p>
                        </div>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <div x-show="!loading && !error && meta.total > 0" x-cloak
        class="flex flex-col gap-3 border-t border-gray-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6 dark:border-gray-800">
        <p class="text-sm text-gray-500 dark:text-gray-400" x-text="meta.summary"></p>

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
