@extends('layouts.app')

@section('content')
    <x-common.page-breadcrumb page-title="mypolka.cabinet.reviews.title" />

    <div class="mb-6">
        <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">
            {{ __('mypolka.cabinet.reviews.title') }}
        </h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            {{ __('mypolka.cabinet.reviews.subtitle') }}
        </p>
    </div>

    <div class="space-y-6">
        <x-cabinet.reviews-summary />

        <x-cabinet.table-shell :endpoint="route('api.cabinet.reviews')"
            :allowed-sorts="['name', 'date', 'rating', 'status']"
            :filter-keys="['rating', 'answered']"
            :allowed-filters="[
                'rating' => ['1', '2', '3', '4', '5'],
                'answered' => ['answered', 'unanswered'],
            ]"
            default-sort="date" default-dir="desc" :skeleton-columns="6"
            :empty-text="__('mypolka.cabinet.table.empty_reviews')" empty-icon="chat">
            <x-slot:filters>
                <x-ui.dropdown-menu>
                    <x-ui.dropdown-menu.trigger as-child>
                        <x-ui.button variant="outline" size="sm" class="gap-2">
                            <span x-show="filters.rating" x-cloak class="size-1.5 rounded-full bg-brand-500"></span>
                            {{ __('mypolka.fields.rating') }}
                            <x-svg.chevron-down class="size-4" />
                        </x-ui.button>
                    </x-ui.dropdown-menu.trigger>

                    <x-ui.dropdown-menu.content class="w-48 p-2">
                        <div x-on:click="setFilter('rating', '')">
                            <x-ui.dropdown-menu.item class="p-0">
                                <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                    <span class="flex-1">{{ __('mypolka.cabinet.reviews.filters.all_ratings') }}</span>
                                    <x-svg.check x-show="filters.rating === ''" x-cloak class="size-4 text-brand-500 dark:text-brand-400" />
                                </span>
                            </x-ui.dropdown-menu.item>
                        </div>

                        @foreach ([5, 4, 3, 2, 1] as $rating)
                            <div x-on:click="setFilter('rating', '{{ $rating }}')">
                                <x-ui.dropdown-menu.item class="p-0">
                                    <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                        <span class="flex-1">{{ $rating }}★</span>
                                        <x-svg.check x-show="filters.rating === '{{ $rating }}'" x-cloak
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
                            <span x-show="filters.answered" x-cloak class="size-1.5 rounded-full bg-brand-500"></span>
                            {{ __('mypolka.fields.response') }}
                            <x-svg.chevron-down class="size-4" />
                        </x-ui.button>
                    </x-ui.dropdown-menu.trigger>

                    <x-ui.dropdown-menu.content class="w-56 p-2">
                        <div x-on:click="setFilter('answered', '')">
                            <x-ui.dropdown-menu.item class="p-0">
                                <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                    <span class="flex-1">{{ __('mypolka.cabinet.reviews.filters.all_responses') }}</span>
                                    <x-svg.check x-show="filters.answered === ''" x-cloak class="size-4 text-brand-500 dark:text-brand-400" />
                                </span>
                            </x-ui.dropdown-menu.item>
                        </div>

                        @foreach (['answered', 'unanswered'] as $response)
                            <div x-on:click="setFilter('answered', '{{ $response }}')">
                                <x-ui.dropdown-menu.item class="p-0">
                                    <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                        <span class="flex-1">{{ __('mypolka.cabinet.reviews.statuses.'.$response) }}</span>
                                        <x-svg.check x-show="filters.answered === '{{ $response }}'" x-cloak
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
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.rating')" sort-key="rating" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.review')" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.response')" sort-key="status" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.published')" sort-key="date" />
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
                                    <p class="max-w-56 truncate text-sm font-medium text-gray-800 dark:text-white/90"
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
                        <td class="px-4 py-4">
                            <span data-slot="badge" :class="row.rating.badge_class" x-text="row.rating.stars"></span>
                        </td>
                        <td class="px-4 py-4">
                            <p class="line-clamp-2 max-w-md text-sm text-gray-600 dark:text-gray-300" x-text="row.text"></p>
                            <p class="mt-1 text-xs text-gray-400 dark:text-gray-500" x-text="row.author"></p>
                        </td>
                        <td class="px-4 py-4">
                            <span data-slot="badge" :class="row.status.badge_class" x-text="row.status.label"></span>
                        </td>
                        <td class="px-4 py-4 text-sm whitespace-nowrap text-gray-500 dark:text-gray-400"
                            x-text="row.published_formatted"></td>
                        <td class="px-4 py-4">
                            <x-ui.button type="button" variant="ghost" size="xs" class="text-brand-600 dark:text-brand-400"
                                x-on:click="$dispatch('open-review-reply', { review: row })">
                                <span x-show="!row.answered">{{ __('mypolka.cabinet.reviews.actions.reply') }}</span>
                                <span x-show="row.answered">{{ __('mypolka.cabinet.reviews.actions.change_answer') }}</span>
                            </x-ui.button>
                        </td>
                    </tr>
                </template>
            </x-slot:rows>
        </x-cabinet.table-shell>

        <x-cabinet.review-reply-dialog />
    </div>
@endsection
