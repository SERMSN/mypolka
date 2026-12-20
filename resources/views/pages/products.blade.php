@extends('layouts.app')

@use('App\Support\Cabinet\ProductStatus')

@section('content')
    <x-common.page-breadcrumb page-title="mypolka.cabinet.products.title" />

    <div class="mb-6">
        <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">
            {{ __('mypolka.cabinet.products.title') }}
        </h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            {{ __('mypolka.cabinet.products.subtitle') }}
        </p>
    </div>

    <div class="space-y-6">
        <x-cabinet.insights :endpoint="route('api.cabinet.products.insights')" :skeleton-cards="6" />

        <x-cabinet.table-shell :endpoint="route('api.cabinet.products')"
            :allowed-sorts="['name', 'price', 'cost', 'margin', 'stock', 'units', 'revenue', 'status']"
            :filter-keys="['status']"
            :allowed-filters="['status' => ProductStatus::values()]"
            default-sort="name" :skeleton-columns="9"
            :empty-text="__('mypolka.cabinet.table.empty_products')" empty-icon="box">
            <x-slot:filters>
                <x-ui.dropdown-menu>
                    <x-ui.dropdown-menu.trigger as-child>
                        <x-ui.button variant="outline" size="sm" class="gap-2">
                            <span x-show="filters.status" x-cloak class="size-1.5 rounded-full bg-brand-500"></span>
                            {{ __('mypolka.fields.status') }}
                            <x-svg.chevron-down class="size-4" />
                        </x-ui.button>
                    </x-ui.dropdown-menu.trigger>

                    <x-ui.dropdown-menu.content class="w-56 p-2">
                        <div x-on:click="setFilter('status', '')">
                            <x-ui.dropdown-menu.item class="p-0">
                                <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                    <span class="flex-1">{{ __('mypolka.cabinet.products.filters.all_statuses') }}</span>
                                    <x-svg.check x-show="filters.status === ''" x-cloak class="size-4 text-brand-500 dark:text-brand-400" />
                                </span>
                            </x-ui.dropdown-menu.item>
                        </div>

                        @foreach (ProductStatus::cases() as $status)
                            <div x-on:click="setFilter('status', '{{ $status->value }}')">
                                <x-ui.dropdown-menu.item class="p-0">
                                    <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                        <span class="flex-1">{{ $status->label() }}</span>
                                        <x-svg.check x-show="filters.status === '{{ $status->value }}'" x-cloak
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
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.price')" sort-key="price" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.cost')" sort-key="cost" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.margin')" sort-key="margin" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.stock')" sort-key="stock" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.units')" sort-key="units" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.revenue')" sort-key="revenue" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.status')" sort-key="status" />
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
                                    <p class="max-w-72 truncate text-sm font-medium text-gray-800 dark:text-white/90"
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
                        <td class="px-4 py-4 text-sm whitespace-nowrap text-gray-600 dark:text-gray-300" x-text="row.store"></td>
                        <td class="px-4 py-4 text-end text-sm tabular-nums whitespace-nowrap text-gray-700 dark:text-gray-200"
                            x-text="row.price"></td>
                        <td class="px-4 py-4 text-end text-sm tabular-nums whitespace-nowrap text-gray-500 dark:text-gray-400"
                            x-text="row.cost"></td>
                        <td class="px-4 py-4 text-end text-sm tabular-nums whitespace-nowrap"
                            x-bind:class="row.margin_low
                                ? 'text-error-600 dark:text-error-500'
                                : 'text-success-600 dark:text-success-500'"
                            x-text="row.margin"></td>
                        <td class="px-4 py-4 text-end text-sm tabular-nums whitespace-nowrap text-gray-700 dark:text-gray-200"
                            x-text="row.stock"></td>
                        <td class="px-4 py-4 text-end text-sm tabular-nums whitespace-nowrap text-gray-600 dark:text-gray-300"
                            x-text="row.sales.units"></td>
                        <td class="px-4 py-4 text-end text-sm font-medium tabular-nums whitespace-nowrap text-gray-800 dark:text-white/90"
                            x-text="row.sales.revenue"></td>
                        <td class="px-4 py-4">
                            <span data-slot="badge" :class="row.status.badge_class" x-text="row.status.label"></span>
                        </td>
                    </tr>
                </template>
            </x-slot:rows>
        </x-cabinet.table-shell>
    </div>
@endsection
