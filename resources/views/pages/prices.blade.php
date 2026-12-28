@extends('layouts.app')

@section('content')
    <x-common.page-breadcrumb page-title="mypolka.cabinet.prices.title" />

    <div class="mb-6">
        <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">
            {{ __('mypolka.cabinet.prices.title') }}
        </h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            {{ __('mypolka.cabinet.prices.subtitle') }}
        </p>
    </div>

    <div class="space-y-6">
        <x-cabinet.insights :endpoint="route('api.cabinet.prices.insights')" :skeleton-cards="4" />

        <x-cabinet.table-shell :endpoint="route('api.cabinet.prices')"
            :allowed-sorts="['name', 'price', 'change', 'min', 'max', 'updated']"
            default-sort="name" :skeleton-columns="8"
            :empty-text="__('mypolka.cabinet.table.empty_prices')" empty-icon="box">
            <x-slot:head>
                <tr>
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.product')" sort-key="name" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.price')" sort-key="price" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.cost')" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.change')" sort-key="change" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.min')" sort-key="min" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.max')" sort-key="max" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.updated')" sort-key="updated" />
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
                                    <p class="max-w-72 truncate text-sm font-medium text-gray-800 dark:text-white/90"
                                        x-text="row.name"></p>
                                    <p class="mt-1 flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                                        <span class="size-1.5 shrink-0 rounded-full" x-bind:class="row.marketplace.dot_class"></span>
                                        <span x-text="row.marketplace.short_label"></span>
                                        <span class="text-gray-300 dark:text-gray-600">·</span>
                                        <span class="truncate" x-text="row.store"></span>
                                        <span class="text-gray-300 dark:text-gray-600">·</span>
                                        <span x-text="row.sku"></span>
                                    </p>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-4 text-end text-sm font-medium tabular-nums whitespace-nowrap text-gray-800 dark:text-white/90"
                            x-text="row.price"></td>
                        <td class="px-4 py-4 text-end text-sm tabular-nums whitespace-nowrap text-gray-600 dark:text-gray-300"
                            x-text="row.cost"></td>
                        <td class="px-4 py-4 text-end text-sm font-medium tabular-nums whitespace-nowrap"
                            x-bind:class="row.change_tone === 'green'
                                ? 'text-success-600 dark:text-success-500'
                                : (row.change_tone === 'red'
                                    ? 'text-error-600 dark:text-error-500'
                                    : 'text-gray-500 dark:text-gray-400')"
                            x-text="row.change"></td>
                        <td class="px-4 py-4 text-end text-sm tabular-nums whitespace-nowrap text-gray-600 dark:text-gray-300"
                            x-text="row.min"></td>
                        <td class="px-4 py-4 text-end text-sm tabular-nums whitespace-nowrap text-gray-600 dark:text-gray-300"
                            x-text="row.max"></td>
                        <td class="px-4 py-4 text-sm whitespace-nowrap text-gray-500 dark:text-gray-400"
                            x-text="row.updated"></td>
                        <td class="px-4 py-4">
                            <x-ui.button type="button" variant="ghost" size="xs" class="text-brand-600 dark:text-brand-400"
                                x-on:click="$dispatch('open-price-history', { id: row.id })">
                                {{ __('mypolka.cabinet.prices.actions.history') }}
                            </x-ui.button>
                        </td>
                    </tr>
                </template>
            </x-slot:rows>
        </x-cabinet.table-shell>

        <x-cabinet.price-history-dialog />
    </div>
@endsection
