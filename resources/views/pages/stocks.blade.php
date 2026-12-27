@extends('layouts.app')

@section('content')
    <x-common.page-breadcrumb page-title="mypolka.cabinet.stocks.title" />

    <div class="mb-6">
        <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">
            {{ __('mypolka.cabinet.stocks.title') }}
        </h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            {{ __('mypolka.cabinet.stocks.subtitle') }}
        </p>
    </div>

    <div class="space-y-6">
        <x-cabinet.insights :endpoint="route('api.cabinet.stocks.insights')" :skeleton-cards="4" />

        <x-cabinet.table-shell :endpoint="route('api.cabinet.stocks')"
            :allowed-sorts="['name', 'available', 'avg_daily_sales', 'days_of_stock', 'in_transit']"
            :filter-keys="['warehouse']"
            :allowed-filters="['warehouse' => array_keys($warehouses)]"
            default-sort="days_of_stock" :skeleton-columns="8"
            :empty-text="__('mypolka.cabinet.table.empty_stocks')" empty-icon="box">
            <x-slot:filters>
                <x-ui.dropdown-menu>
                    <x-ui.dropdown-menu.trigger as-child>
                        <x-ui.button variant="outline" size="sm" class="gap-2">
                            <span x-show="filters.warehouse" x-cloak class="size-1.5 rounded-full bg-brand-500"></span>
                            {{ __('mypolka.fields.warehouse') }}
                            <x-svg.chevron-down class="size-4" />
                        </x-ui.button>
                    </x-ui.dropdown-menu.trigger>

                    <x-ui.dropdown-menu.content class="w-64 p-2">
                        <div x-on:click="setFilter('warehouse', '')">
                            <x-ui.dropdown-menu.item class="p-0">
                                <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                    <span class="flex-1">{{ __('mypolka.cabinet.stocks.filters.all_warehouses') }}</span>
                                    <x-svg.check x-show="filters.warehouse === ''" x-cloak class="size-4 text-brand-500 dark:text-brand-400" />
                                </span>
                            </x-ui.dropdown-menu.item>
                        </div>

                        @foreach ($warehouses as $warehouse)
                            <div x-on:click="setFilter('warehouse', '{{ $warehouse['id'] }}')">
                                <x-ui.dropdown-menu.item class="p-0">
                                    <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                        <span class="flex-1">{{ $warehouse['name'] }}</span>
                                        <x-svg.check x-show="filters.warehouse === '{{ $warehouse['id'] }}'" x-cloak
                                            class="size-4 text-brand-500 dark:text-brand-400" />
                                    </span>
                                </x-ui.dropdown-menu.item>
                            </div>
                        @endforeach
                    </x-ui.dropdown-menu.content>
                </x-ui.dropdown-menu>
            </x-slot:filters>

            <x-slot:head>
                <tr>
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.product')" sort-key="name" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.store')" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.warehouse')" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.available')" sort-key="available" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.avg_daily_sales')" sort-key="avg_daily_sales" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.days_of_stock')" sort-key="days_of_stock" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.in_transit')" sort-key="in_transit" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.actions')" />
                </tr>
            </x-slot:head>

            <x-slot:rows>
                <template x-for="row in rows" :key="row.id">
                    <tr class="transition-colors hover:bg-gray-50/70 dark:hover:bg-white/[0.02]">
                        <td class="px-4 py-4">
                            <div class="flex items-center gap-3">
                                <div class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-xs font-semibold text-brand-600 dark:bg-brand-500/10 dark:text-brand-400"
                                    x-text="row.initials"></div>
                                <div class="min-w-0">
                                    <p class="max-w-64 truncate text-sm font-medium text-gray-800 dark:text-white/90"
                                        x-text="row.name"></p>
                                    <p class="mt-1 flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                                        <span class="size-1.5 shrink-0 rounded-full" x-bind:class="row.marketplace.dot_class"></span>
                                        <span x-text="row.marketplace.short_label"></span>
                                        <span class="text-gray-300 dark:text-gray-600">·</span>
                                        <span x-text="row.sku"></span>
                                    </p>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-4 text-sm whitespace-nowrap text-gray-600 dark:text-gray-300">
                            <span class="inline-flex items-center gap-2">
                                <span class="size-1.5 shrink-0 rounded-full" x-bind:class="row.marketplace.dot_class"></span>
                                <span x-text="row.store"></span>
                            </span>
                        </td>
                        <td class="px-4 py-4 text-sm whitespace-nowrap text-gray-600 dark:text-gray-300" x-text="row.warehouse.name"></td>
                        <td class="px-4 py-4 text-end text-sm tabular-nums whitespace-nowrap text-gray-700 dark:text-gray-200"
                            x-text="row.available"></td>
                        <td class="px-4 py-4 text-end text-sm tabular-nums whitespace-nowrap text-gray-600 dark:text-gray-300"
                            x-text="row.avg_daily_sales"></td>
                        <td class="px-4 py-4 text-end">
                            <span x-show="row.days_of_stock !== null" data-slot="badge" :class="row.days_badge_class"
                                x-text="row.days_of_stock"></span>
                            <span x-show="row.days_of_stock === null" class="text-sm text-gray-400">&mdash;</span>
                        </td>
                        <td class="px-4 py-4 text-end text-sm tabular-nums whitespace-nowrap text-gray-600 dark:text-gray-300"
                            x-text="row.in_transit"></td>
                        <td class="px-4 py-4">
                            <x-ui.button type="button" variant="ghost" size="xs" class="text-brand-600 dark:text-brand-400"
                                x-on:click="$dispatch('open-stock-history', {
                                    id: row.id,
                                    listing_id: row.listing_id,
                                    warehouse: row.warehouse,
                                    scheme: row.scheme,
                                })">
                                {{ __('mypolka.cabinet.stocks.actions.history') }}
                            </x-ui.button>
                        </td>
                    </tr>
                </template>
            </x-slot:rows>
        </x-cabinet.table-shell>

        <x-cabinet.stock-history-dialog />
    </div>
@endsection
