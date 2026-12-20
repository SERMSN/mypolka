@extends('layouts.app')

@use('App\Support\Cabinet\CardCheck')
@use('App\Support\Cabinet\CardQualityStatus')

@section('content')
    <x-common.page-breadcrumb page-title="mypolka.cabinet.product_cards.title" />

    <div class="mb-6">
        <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">
            {{ __('mypolka.cabinet.product_cards.title') }}
        </h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            {{ __('mypolka.cabinet.product_cards.subtitle') }}
        </p>
    </div>

    <div class="space-y-6">
        <x-cabinet.insights :endpoint="route('api.cabinet.product-cards.insights')" :skeleton-cards="4" />

        <x-cabinet.table-shell :endpoint="route('api.cabinet.product-cards.index')"
            :allowed-sorts="['name', 'completeness', 'rating', 'issues']"
            :filter-keys="['status', 'missing']"
            :allowed-filters="[
                'status' => CardQualityStatus::values(),
                'missing' => CardCheck::values(),
            ]"
            default-sort="issues" default-dir="desc" :skeleton-columns="7"
            :empty-text="__('mypolka.cabinet.table.empty_product_cards')" empty-icon="page">
            <x-slot:filters>
                <x-ui.dropdown-menu>
                    <x-ui.dropdown-menu.trigger as-child>
                        <x-ui.button variant="outline" size="sm" class="gap-2">
                            <span x-show="filters.status" x-cloak class="size-1.5 rounded-full bg-brand-500"></span>
                            {{ __('mypolka.cabinet.columns.content_rating') }}
                            <x-svg.chevron-down class="size-4" />
                        </x-ui.button>
                    </x-ui.dropdown-menu.trigger>

                    <x-ui.dropdown-menu.content class="w-56 p-2">
                        <div x-on:click="setFilter('status', '')">
                            <x-ui.dropdown-menu.item class="p-0">
                                <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                    <span class="flex-1">{{ __('mypolka.cabinet.product_cards.filters.all_statuses') }}</span>
                                    <x-svg.check x-show="filters.status === ''" x-cloak class="size-4 text-brand-500 dark:text-brand-400" />
                                </span>
                            </x-ui.dropdown-menu.item>
                        </div>

                        @foreach (CardQualityStatus::cases() as $status)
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
                            <span x-show="filters.missing" x-cloak class="size-1.5 rounded-full bg-brand-500"></span>
                            {{ __('mypolka.fields.missing') }}
                            <x-svg.chevron-down class="size-4" />
                        </x-ui.button>
                    </x-ui.dropdown-menu.trigger>

                    <x-ui.dropdown-menu.content class="w-64 p-2">
                        <div x-on:click="setFilter('missing', '')">
                            <x-ui.dropdown-menu.item class="p-0">
                                <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                    <span class="flex-1">{{ __('mypolka.cabinet.product_cards.filters.all_missing') }}</span>
                                    <x-svg.check x-show="filters.missing === ''" x-cloak class="size-4 text-brand-500 dark:text-brand-400" />
                                </span>
                            </x-ui.dropdown-menu.item>
                        </div>

                        @foreach (CardCheck::cases() as $check)
                            <div x-on:click="setFilter('missing', '{{ $check->value }}')">
                                <x-ui.dropdown-menu.item class="p-0">
                                    <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                        <span class="flex-1">{{ $check->label() }}</span>
                                        <x-svg.check x-show="filters.missing === '{{ $check->value }}'" x-cloak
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
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.completeness')" sort-key="completeness" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.content_rating')" sort-key="rating" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.issues')" sort-key="issues" align="end" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.category')" />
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
                                    <p class="max-w-72 truncate text-sm font-medium text-gray-800 dark:text-white/90" x-text="row.name"></p>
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
                        <td class="px-4 py-4 text-end text-sm font-medium tabular-nums whitespace-nowrap"
                            x-bind:class="row.completeness_tone === 'success'
                                ? 'text-success-600 dark:text-success-500'
                                : (row.completeness_tone === 'warning'
                                    ? 'text-warning-600 dark:text-warning-500'
                                    : 'text-error-600 dark:text-error-500')"
                            x-text="row.completeness"></td>
                        <td class="px-4 py-4 text-end">
                            <span data-slot="badge" :class="row.rating_badge_class" x-text="row.rating"></span>
                        </td>
                        <td class="px-4 py-4 text-end">
                            <span data-slot="badge" :class="row.issues_badge_class" x-text="row.issues"></span>
                        </td>
                        <td class="px-4 py-4 text-sm whitespace-nowrap text-gray-600 dark:text-gray-300" x-text="row.category"></td>
                        <td class="px-4 py-4">
                            <x-ui.button type="button" variant="ghost" size="xs" class="text-brand-600 dark:text-brand-400"
                                x-on:click="$dispatch('open-product-card-details', { id: row.id })">
                                {{ __('mypolka.cabinet.product_cards.table.action') }}
                            </x-ui.button>
                        </td>
                    </tr>
                </template>
            </x-slot:rows>
        </x-cabinet.table-shell>

        <x-cabinet.product-card-detail-dialog />
    </div>
@endsection
