@extends('layouts.app')

@use('App\Support\Cabinet\FinanceType')

@section('content')
    <x-common.page-breadcrumb page-title="mypolka.cabinet.finance.title" />

    <div class="mb-6">
        <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">
            {{ __('mypolka.cabinet.finance.title') }}
        </h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            {{ __('mypolka.cabinet.finance.subtitle') }}
        </p>
    </div>

    <div class="space-y-6">
        <x-cabinet.insights :endpoint="route('api.cabinet.finance.insights')" :skeleton-cards="4" />

        <x-cabinet.table-shell :endpoint="route('api.cabinet.finance')"
            :allowed-sorts="['date', 'type', 'amount']"
            :filter-keys="['type', 'store']"
            :allowed-filters="[
                'type' => FinanceType::values(),
                'store' => array_column($accounts, 'id'),
            ]"
            default-sort="date" default-dir="desc" :skeleton-columns="6"
            :empty-text="__('mypolka.cabinet.table.empty_finance')" empty-icon="file">
            <x-slot:filters>
                <x-ui.dropdown-menu>
                    <x-ui.dropdown-menu.trigger as-child>
                        <x-ui.button variant="outline" size="sm" class="gap-2">
                            <span x-show="filters.type" x-cloak class="size-1.5 rounded-full bg-brand-500"></span>
                            {{ __('mypolka.fields.type') }}
                            <x-svg.chevron-down class="size-4" />
                        </x-ui.button>
                    </x-ui.dropdown-menu.trigger>

                    <x-ui.dropdown-menu.content class="w-56 p-2">
                        <div x-on:click="setFilter('type', '')">
                            <x-ui.dropdown-menu.item class="p-0">
                                <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                    <span class="flex-1">{{ __('mypolka.cabinet.finance.filters.all_types') }}</span>
                                    <x-svg.check x-show="filters.type === ''" x-cloak class="size-4 text-brand-500 dark:text-brand-400" />
                                </span>
                            </x-ui.dropdown-menu.item>
                        </div>

                        @foreach (FinanceType::cases() as $type)
                            <div x-on:click="setFilter('type', '{{ $type->value }}')">
                                <x-ui.dropdown-menu.item class="p-0">
                                    <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                        <span class="flex-1">{{ $type->label() }}</span>
                                        <x-svg.check x-show="filters.type === '{{ $type->value }}'" x-cloak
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
                            <span x-show="filters.store" x-cloak class="size-1.5 rounded-full bg-brand-500"></span>
                            {{ __('mypolka.fields.store') }}
                            <x-svg.chevron-down class="size-4" />
                        </x-ui.button>
                    </x-ui.dropdown-menu.trigger>

                    <x-ui.dropdown-menu.content class="w-64 p-2">
                        <div x-on:click="setFilter('store', '')">
                            <x-ui.dropdown-menu.item class="p-0">
                                <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                    <span class="flex-1">{{ __('mypolka.cabinet.finance.filters.all_stores') }}</span>
                                    <x-svg.check x-show="filters.store === ''" x-cloak class="size-4 text-brand-500 dark:text-brand-400" />
                                </span>
                            </x-ui.dropdown-menu.item>
                        </div>

                        @foreach ($accounts as $account)
                            <div x-on:click="setFilter('store', '{{ $account['id'] }}')">
                                <x-ui.dropdown-menu.item class="p-0">
                                    <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                        <span class="flex-1">{{ $account['name'] }}</span>
                                        <x-svg.check x-show="filters.store === '{{ $account['id'] }}'" x-cloak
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
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.date')" sort-key="date" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.operation')" sort-key="type" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.amount')" sort-key="amount" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.store')" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.description')" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.document')" />
                </tr>
            </x-slot:head>

            <x-slot:rows>
                <template x-for="row in rows" :key="row.id">
                    <tr class="transition-colors hover:bg-gray-50/70 dark:hover:bg-white/[0.02]">
                        <td class="px-4 py-4 text-sm whitespace-nowrap text-gray-600 dark:text-gray-300" x-text="row.date"></td>
                        <td class="px-4 py-4">
                            <span data-slot="badge" :class="row.type.badge_class" x-text="row.type.label"></span>
                        </td>
                        <td class="px-4 py-4 text-end text-sm font-medium tabular-nums whitespace-nowrap"
                            x-bind:class="row.positive
                                ? 'text-success-600 dark:text-success-500'
                                : 'text-error-600 dark:text-error-500'"
                            x-text="row.amount"></td>
                        <td class="px-4 py-4 text-sm whitespace-nowrap text-gray-600 dark:text-gray-300">
                            <span class="inline-flex items-center gap-2">
                                <span class="size-1.5 shrink-0 rounded-full" x-bind:class="row.marketplace.dot_class"></span>
                                <span x-text="row.store"></span>
                            </span>
                        </td>
                        <td class="px-4 py-4 text-sm whitespace-nowrap text-gray-500 dark:text-gray-400" x-text="row.description"></td>
                        <td class="px-4 py-4 font-mono text-xs whitespace-nowrap text-gray-400 dark:text-gray-500"
                            x-text="row.document"></td>
                    </tr>
                </template>
            </x-slot:rows>
        </x-cabinet.table-shell>
    </div>
@endsection
