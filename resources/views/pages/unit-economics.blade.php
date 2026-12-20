@extends('layouts.app')

@section('content')
    <x-common.page-breadcrumb page-title="mypolka.cabinet.unit_economics.title" />

    <div class="mb-6">
        <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">
            {{ __('mypolka.cabinet.unit_economics.title') }}
        </h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            {{ __('mypolka.cabinet.unit_economics.subtitle') }}
        </p>
    </div>

    <div class="space-y-6">
        <x-cabinet.unit-economics-summary />

        <x-cabinet.table-shell :endpoint="route('api.cabinet.unit-economics.index')"
            :allowed-sorts="['name', 'price', 'units', 'revenue', 'profit', 'margin', 'drr', 'profit_per_unit']"
            default-sort="profit" default-dir="desc" :skeleton-columns="11"
            :empty-text="__('mypolka.cabinet.table.empty_unit_economics')" empty-icon="bar-chart">
            <x-slot:head>
                <tr>
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.product')" sort-key="name" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.store')" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.price')" sort-key="price" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.units')" sort-key="units" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.revenue')" sort-key="revenue" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.expenses')" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.profit')" sort-key="profit" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.margin')" sort-key="margin" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.drr')" sort-key="drr" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.profit_per_unit')" sort-key="profit_per_unit" align="end" />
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
                        <td class="px-4 py-4 text-sm whitespace-nowrap text-gray-600 dark:text-gray-300" x-text="row.store"></td>
                        <td class="px-4 py-4 text-end text-sm tabular-nums whitespace-nowrap text-gray-700 dark:text-gray-200"
                            x-text="row.price"></td>
                        <td class="px-4 py-4 text-end text-sm tabular-nums whitespace-nowrap text-gray-600 dark:text-gray-300"
                            x-text="row.units"></td>
                        <td class="px-4 py-4 text-end text-sm tabular-nums whitespace-nowrap text-gray-700 dark:text-gray-200"
                            x-text="row.revenue"></td>
                        <td class="px-4 py-4 text-end text-sm tabular-nums whitespace-nowrap text-gray-500 dark:text-gray-400"
                            x-text="row.expenses"></td>
                        <td class="px-4 py-4 text-end text-sm font-semibold tabular-nums whitespace-nowrap"
                            x-bind:class="row.profit_tone === 'green'
                                ? 'text-success-600 dark:text-success-500'
                                : 'text-error-600 dark:text-error-500'"
                            x-text="row.profit"></td>
                        <td class="px-4 py-4 text-end text-sm tabular-nums whitespace-nowrap"
                            x-bind:class="row.margin_tone === 'green'
                                ? 'text-success-600 dark:text-success-500'
                                : (row.margin_tone === 'amber'
                                    ? 'text-warning-600 dark:text-warning-500'
                                    : 'text-error-600 dark:text-error-500')"
                            x-text="row.margin"></td>
                        <td class="px-4 py-4 text-end text-sm tabular-nums whitespace-nowrap"
                            x-bind:class="row.drr_tone === 'green'
                                ? 'text-success-600 dark:text-success-500'
                                : (row.drr_tone === 'amber'
                                    ? 'text-warning-600 dark:text-warning-500'
                                    : 'text-error-600 dark:text-error-500')"
                            x-text="row.drr"></td>
                        <td class="px-4 py-4 text-end text-sm tabular-nums whitespace-nowrap text-gray-700 dark:text-gray-200"
                            x-text="row.profit_per_unit"></td>
                        <td class="px-4 py-4">
                            <x-ui.button type="button" variant="ghost" size="xs" class="text-brand-600 dark:text-brand-400"
                                x-on:click="$dispatch('open-unit-economics-details', { id: row.id })">
                                {{ __('mypolka.cabinet.unit_economics.table.action') }}
                            </x-ui.button>
                        </td>
                    </tr>
                </template>
            </x-slot:rows>
        </x-cabinet.table-shell>

        <p class="text-xs text-gray-500 dark:text-gray-400">
            {{ __('mypolka.cabinet.unit_economics.table.hint') }}
        </p>

        <x-cabinet.unit-economics-detail-dialog />
    </div>
@endsection
