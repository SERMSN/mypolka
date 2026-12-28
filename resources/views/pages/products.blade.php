@extends('layouts.app')

@use('App\Support\Cabinet\ProductStatus')
@use('App\Support\Ui\ButtonVariants')

@php
    $costImport = session('cost_import');
@endphp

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

    @if (! $canEditCosts)
        <x-ui.alert variant="info" class="mb-6 p-4">
            <x-svg.info class="size-5" />
            <x-ui.alert.description>{{ __('mypolka.costs.select_store') }}</x-ui.alert.description>
        </x-ui.alert>
    @endif

    <div
        class="space-y-6"
        x-data="productCosts({{ Js::from([
            'endpoint' => route('api.cabinet.products.cost'),
            'csrf' => csrf_token(),
            'labels' => [
                'saved' => __('mypolka.costs.inline.saved'),
                'saveError' => __('mypolka.costs.inline.error'),
                'invalidCost' => __('mypolka.costs.import.errors.invalid_cost'),
            ],
        ]) }})">

        <x-cabinet.insights :endpoint="route('api.cabinet.products.insights')" :skeleton-cards="6" />

        <div class="space-y-3">
            @if ($canEditCosts)
                <div class="flex flex-wrap items-center justify-end gap-2">
                    <x-ui.button as="a" href="{{ route('products.costs.template') }}" variant="outline" size="sm">
                        <x-svg.file class="size-4" />
                        {{ __('mypolka.costs.actions.download_template') }}
                    </x-ui.button>
                    <x-ui.button as="a" href="{{ route('products.costs.template', ['missing' => 1]) }}" variant="outline" size="sm">
                        {{ __('mypolka.costs.actions.download_missing') }}
                    </x-ui.button>
                    <form method="POST" action="{{ route('products.costs.import') }}" enctype="multipart/form-data">
                        @csrf
                        <label for="cost-import-file" class="{{ ButtonVariants::classes('default', 'sm', 'cursor-pointer gap-2') }}">
                            <x-svg.upload class="size-4" />
                            {{ __('mypolka.costs.actions.upload') }}
                        </label>
                        <input id="cost-import-file" type="file" name="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                            class="sr-only" x-on:change="$el.form.submit()">
                    </form>
                    <x-ui.button as="a" href="{{ route('products.costs.history') }}" variant="outline" size="sm">
                        <x-svg.time class="size-4" />
                        {{ __('mypolka.costs.actions.history') }}
                    </x-ui.button>
                </div>
            @endif

            @if ($costImport)
                <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-theme-xs dark:border-gray-800 dark:bg-white/[0.03]">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                        <div>
                            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                                {{ __('mypolka.costs.import.title') }}
                            </h2>
                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                {{ __('mypolka.costs.import.file', ['file' => $costImport['file_name'] ?? '—']) }}
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <span class="rounded-full bg-gray-100 px-2.5 py-1 text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                                {{ __('mypolka.costs.import.total') }}: {{ $costImport['total'] ?? 0 }}
                            </span>
                            <span class="rounded-full bg-success-50 px-2.5 py-1 text-success-700 dark:bg-success-500/10 dark:text-success-400">
                                {{ __('mypolka.costs.import.valid') }}: {{ $costImport['valid_count'] ?? 0 }}
                            </span>
                            <span class="rounded-full bg-gray-100 px-2.5 py-1 text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                                {{ __('mypolka.costs.import.skipped') }}: {{ $costImport['skipped'] ?? 0 }}
                            </span>
                            @if (($costImport['issue_count'] ?? 0) > 0)
                                <span class="rounded-full bg-warning-50 px-2.5 py-1 text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">
                                    {{ __('mypolka.costs.import.issues') }}: {{ $costImport['issue_count'] }}
                                </span>
                            @endif
                        </div>
                    </div>

                    @if (! empty($costImport['sample']))
                        <div class="mt-4">
                            <p class="mb-2 text-xs font-medium text-gray-500 dark:text-gray-400">
                                {{ __('mypolka.costs.import.sample_title') }}
                            </p>
                            <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-800">
                                <table class="min-w-full divide-y divide-gray-200 text-left text-xs dark:divide-gray-800">
                                    <thead class="bg-gray-50 dark:bg-white/[0.03]">
                                        <tr>
                                        <th scope="col" class="px-4 py-2.5 font-medium text-gray-500 dark:text-gray-400">{{ __('mypolka.costs.import.row') }}</th>
                                        <th scope="col" class="px-4 py-2.5 font-medium text-gray-500 dark:text-gray-400">{{ __('mypolka.fields.sku') }}</th>
                                        <th scope="col" class="px-4 py-2.5 font-medium text-gray-500 dark:text-gray-400">{{ __('mypolka.cabinet.columns.product') }}</th>
                                        <th scope="col" class="px-4 py-2.5 font-medium text-gray-500 dark:text-gray-400">{{ __('mypolka.costs.template.effective_from') }}</th>
                                        <th scope="col" class="px-4 py-2.5 text-end font-medium text-gray-500 dark:text-gray-400">{{ __('mypolka.costs.template.new_cost') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-200 dark:divide-gray-800">
                                        @foreach ($costImport['sample'] as $item)
                                            <tr>
                                                <td class="px-4 py-2.5 text-gray-500 dark:text-gray-400">{{ $item['row'] }}</td>
                                            <td class="px-4 py-2.5 font-mono text-gray-700 dark:text-gray-300">{{ $item['sku'] }}</td>
                                            <td class="px-4 py-2.5 text-gray-700 dark:text-gray-300">{{ $item['name'] }}</td>
                                            <td class="px-4 py-2.5 whitespace-nowrap text-gray-700 dark:text-gray-300">{{ $item['effective_from'] }}</td>
                                            <td class="px-4 py-2.5 text-end font-medium tabular-nums text-gray-800 dark:text-white/90">{{ $item['cost'] }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            @if (($costImport['valid_count'] ?? 0) > count($costImport['sample']))
                                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                                    {{ __('mypolka.costs.import.sample_note', ['count' => count($costImport['sample'])]) }}
                                </p>
                            @endif
                        </div>
                    @endif

                    @if (($costImport['issue_count'] ?? 0) > 0 && ! empty($costImport['issues']))
                        <div class="mt-4 rounded-xl border border-warning-200 bg-warning-50 p-4 dark:border-warning-500/30 dark:bg-warning-500/10">
                            <p class="text-sm font-medium text-warning-700 dark:text-warning-400">
                                {{ __('mypolka.costs.import.issues') }} ({{ $costImport['issue_count'] }})
                            </p>
                            <ul class="mt-2 space-y-1 text-xs text-warning-700 dark:text-warning-300">
                                @foreach ($costImport['issues'] as $issue)
                                    <li>
                                        {{ __('mypolka.costs.import.row') }} {{ $issue['row'] }}@if (! empty($issue['sku'])) ({{ $issue['sku'] }})@endif:
                                        {{ $issue['message'] }}
                                    </li>
                                @endforeach
                            </ul>
                            @if ($costImport['issue_count'] > count($costImport['issues']))
                                <p class="mt-2 text-xs text-warning-700 dark:text-warning-300">
                                    {{ __('mypolka.costs.import.issues_note', ['count' => count($costImport['issues'])]) }}
                                </p>
                            @endif
                        </div>
                    @endif

                    <div class="mt-4 flex flex-wrap items-center gap-2">
                        @if (! empty($costImport['token']))
                            <form method="POST" action="{{ route('products.costs.confirm') }}">
                                @csrf
                                <input type="hidden" name="token" value="{{ $costImport['token'] }}">
                                <x-ui.button type="submit" size="sm">
                                    {{ __('mypolka.costs.import.confirm', ['count' => $costImport['valid_count'] ?? 0]) }}
                                </x-ui.button>
                            </form>
                        @else
                            <p class="text-sm text-gray-500 dark:text-gray-400">
                                {{ __('mypolka.costs.import.no_rows') }}
                            </p>
                        @endif
                        <form method="POST" action="{{ route('products.costs.cancel') }}">
                            @csrf
                            <input type="hidden" name="token" value="{{ $costImport['token'] ?? '' }}">
                            <x-ui.button type="submit" variant="outline" size="sm">
                                {{ __('mypolka.costs.import.cancel') }}
                            </x-ui.button>
                        </form>
                    </div>
                </div>
            @endif

            <x-cabinet.table-shell :endpoint="route('api.cabinet.products')"
            :allowed-sorts="['name', 'price', 'cost', 'margin', 'stock', 'units', 'revenue', 'status']"
            :filter-keys="['status', 'cost']"
            :allowed-filters="['status' => ProductStatus::values(), 'cost' => ['missing']]"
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

                <x-ui.dropdown-menu>
                    <x-ui.dropdown-menu.trigger as-child>
                        <x-ui.button variant="outline" size="sm" class="gap-2">
                            <span x-show="filters.cost" x-cloak class="size-1.5 rounded-full bg-brand-500"></span>
                            {{ __('mypolka.fields.cost') }}
                            <x-svg.chevron-down class="size-4" />
                        </x-ui.button>
                    </x-ui.dropdown-menu.trigger>

                    <x-ui.dropdown-menu.content class="w-56 p-2">
                        <div x-on:click="setFilter('cost', '')">
                            <x-ui.dropdown-menu.item class="p-0">
                                <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                    <span class="flex-1">{{ __('mypolka.cabinet.products.filters.all_costs') }}</span>
                                    <x-svg.check x-show="filters.cost === ''" x-cloak class="size-4 text-brand-500 dark:text-brand-400" />
                                </span>
                            </x-ui.dropdown-menu.item>
                        </div>

                        <div x-on:click="setFilter('cost', 'missing')">
                            <x-ui.dropdown-menu.item class="p-0">
                                <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                    <span class="flex-1">{{ __('mypolka.cabinet.products.filters.without_cost') }}</span>
                                    <x-svg.check x-show="filters.cost === 'missing'" x-cloak class="size-4 text-brand-500 dark:text-brand-400" />
                                </span>
                            </x-ui.dropdown-menu.item>
                        </div>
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
                        <td class="px-4 py-4 text-end text-sm tabular-nums whitespace-nowrap text-gray-500 dark:text-gray-400">
                            @if ($canEditCosts)
                                <template x-if="activeKey !== row.id">
                                    <div class="inline-flex items-center justify-end gap-2">
                                        <span x-text="row.cost"></span>
                                        <button type="button" x-on:click="begin(row.id, row.sku, row.cost_input)"
                                            class="inline-flex items-center gap-1 rounded-md px-1.5 py-1 text-xs font-medium text-gray-500 transition-colors hover:bg-gray-100 hover:text-brand-600 focus-visible:outline-hidden focus-visible:ring-3 focus-visible:ring-brand-500/20 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-brand-400"
                                            title="{{ __('mypolka.costs.inline.edit') }}"
                                            x-bind:aria-label="{{ Js::from(__('mypolka.costs.inline.edit')) }} + ': ' + row.name">
                                            <x-svg.pencil class="size-3.5" />
                                        </button>
                                    </div>
                                </template>
                                <template x-if="activeKey === row.id">
                                    <div class="flex items-center justify-end">
                                        <div class="flex w-48 items-center rounded-lg border border-brand-300 bg-white ps-2 shadow-theme-xs focus-within:border-brand-300 focus-within:ring-3 focus-within:ring-brand-500/20 dark:border-brand-500/40 dark:bg-gray-900">
                                            <input data-cost-input type="text" inputmode="decimal" autocomplete="off" placeholder="—"
                                                x-model="draft"
                                                x-bind:disabled="saving"
                                                x-on:keydown.enter.prevent="accept()"
                                                x-on:keydown.escape.prevent="cancel()"
                                                aria-label="{{ __('mypolka.costs.inline.aria') }}"
                                                class="min-w-0 flex-1 border-0 bg-transparent px-0 py-1.5 text-end text-sm font-medium tabular-nums text-gray-700 placeholder:text-gray-400 focus:ring-0 focus:outline-hidden disabled:opacity-60 dark:text-white/90">
                                            <span class="text-xs text-gray-400 dark:text-gray-500">₽</span>
                                            <button type="button" x-on:click="accept()" x-bind:disabled="saving"
                                                title="{{ __('mypolka.costs.inline.accept') }}"
                                                aria-label="{{ __('mypolka.costs.inline.accept') }}"
                                                class="inline-flex size-7 shrink-0 items-center justify-center rounded-md text-success-600 transition-colors hover:bg-success-50 focus-visible:outline-hidden focus-visible:ring-3 focus-visible:ring-success-500/20 disabled:pointer-events-none disabled:opacity-50 dark:text-success-400 dark:hover:bg-success-500/10">
                                                <x-svg.check class="size-4" />
                                            </button>
                                            <button type="button" x-on:click="cancel()" x-bind:disabled="saving"
                                                title="{{ __('mypolka.costs.inline.reject') }}"
                                                aria-label="{{ __('mypolka.costs.inline.reject') }}"
                                                class="me-1 inline-flex size-7 shrink-0 items-center justify-center rounded-md text-gray-400 transition-colors hover:bg-gray-100 hover:text-error-600 focus-visible:outline-hidden focus-visible:ring-3 focus-visible:ring-gray-300/50 disabled:pointer-events-none disabled:opacity-50 dark:hover:bg-gray-800 dark:hover:text-error-400">
                                                <x-svg.x class="size-4" />
                                            </button>
                                        </div>
                                    </div>
                                </template>
                            @else
                                <span x-text="row.cost"></span>
                            @endif
                        </td>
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
        <div x-show="error || saved" x-cloak
            x-bind:class="error ? 'bg-error-500' : 'bg-gray-900'"
            class="fixed bottom-5 end-5 z-50 max-w-sm rounded-xl px-4 py-3 text-sm font-medium text-white shadow-xl"
            role="status" aria-live="polite">
            <span x-text="error || savedMessage"></span>
        </div>
    </div>
@endsection
