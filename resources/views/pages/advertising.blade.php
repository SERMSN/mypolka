@extends('layouts.app')

@use('App\Support\Cabinet\AdStatus')
@use('App\Support\Cabinet\AdType')

@section('content')
    <x-common.page-breadcrumb page-title="mypolka.cabinet.advertising.title" />

    <div class="mb-6">
        <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">
            {{ __('mypolka.cabinet.advertising.title') }}
        </h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            {{ __('mypolka.cabinet.advertising.subtitle') }}
        </p>
    </div>

    <div class="space-y-6">
        <x-cabinet.advertising-summary />

        <x-cabinet.table-shell :endpoint="route('api.cabinet.advertising')"
            :allowed-sorts="['name', 'status', 'spend', 'revenue', 'drr', 'ctr', 'cpc', 'orders']"
            :filter-keys="['status', 'type']"
            :allowed-filters="['status' => AdStatus::values(), 'type' => AdType::values()]"
            default-sort="name" :skeleton-columns="9"
            :empty-text="__('mypolka.cabinet.table.empty_advertising')" empty-icon="target">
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
                                    <span class="flex-1">{{ __('mypolka.cabinet.advertising.filters.all_statuses') }}</span>
                                    <x-svg.check x-show="filters.status === ''" x-cloak class="size-4 text-brand-500 dark:text-brand-400" />
                                </span>
                            </x-ui.dropdown-menu.item>
                        </div>

                        @foreach (AdStatus::cases() as $status)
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
                                    <span class="flex-1">{{ __('mypolka.cabinet.advertising.filters.all_types') }}</span>
                                    <x-svg.check x-show="filters.type === ''" x-cloak class="size-4 text-brand-500 dark:text-brand-400" />
                                </span>
                            </x-ui.dropdown-menu.item>
                        </div>

                        @foreach (AdType::cases() as $type)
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
            </x-slot:filters>

            <x-slot:head>
                <tr>
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.campaign')" sort-key="name" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.status')" sort-key="status" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.spend')" sort-key="spend" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.revenue')" sort-key="revenue" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.drr')" sort-key="drr" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.ctr')" sort-key="ctr" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.cpc')" sort-key="cpc" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.orders')" sort-key="orders" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.actions')" />
                </tr>
            </x-slot:head>

            <x-slot:rows>
                <template x-for="row in rows" :key="row.id">
                    <tr class="transition-colors hover:bg-gray-50/70 dark:hover:bg-white/[0.02]">
                        <td class="px-4 py-4">
                            <div class="min-w-0">
                                <p class="max-w-64 truncate text-sm font-medium text-gray-800 dark:text-white/90"
                                    x-text="row.name"></p>
                                <p class="mt-1 flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                                    <span class="size-1.5 shrink-0 rounded-full" x-bind:class="row.marketplace.dot_class"></span>
                                    <span class="truncate" x-text="row.account_name"></span>
                                    <span class="text-gray-300 dark:text-gray-600">·</span>
                                    <span x-text="row.type.label"></span>
                                </p>
                            </div>
                        </td>
                        <td class="px-4 py-4">
                            <span data-slot="badge" :class="row.status.badge_class" x-text="row.status.label"></span>
                        </td>
                        <td class="px-4 py-4 text-end text-sm tabular-nums whitespace-nowrap text-gray-700 dark:text-gray-200"
                            x-text="row.spend"></td>
                        <td class="px-4 py-4 text-end text-sm tabular-nums whitespace-nowrap text-gray-700 dark:text-gray-200"
                            x-text="row.revenue"></td>
                        <td class="px-4 py-4 text-end text-sm font-medium tabular-nums whitespace-nowrap"
                            x-bind:class="row.drr_tone === 'red'
                                ? 'text-error-600 dark:text-error-500'
                                : (row.drr_tone === 'amber'
                                    ? 'text-warning-600 dark:text-warning-500'
                                    : 'text-success-600 dark:text-success-500')"
                            x-text="row.drr"></td>
                        <td class="px-4 py-4 text-end text-sm tabular-nums whitespace-nowrap text-gray-600 dark:text-gray-300"
                            x-text="row.ctr"></td>
                        <td class="px-4 py-4 text-end text-sm tabular-nums whitespace-nowrap text-gray-600 dark:text-gray-300"
                            x-text="row.cpc"></td>
                        <td class="px-4 py-4 text-end text-sm tabular-nums whitespace-nowrap text-gray-700 dark:text-gray-200"
                            x-text="row.orders"></td>
                        <td class="px-4 py-4">
                            <x-ui.button type="button" variant="ghost" size="xs" class="text-brand-600 dark:text-brand-400"
                                x-on:click="$dispatch('open-campaign-details', { id: row.id })">
                                {{ __('mypolka.cabinet.advertising.actions.details') }}
                            </x-ui.button>
                        </td>
                    </tr>
                </template>
            </x-slot:rows>
        </x-cabinet.table-shell>

        <x-cabinet.advertising-detail-dialog />
    </div>
@endsection
