@extends('layouts.app')

@use('App\Models\SyncRun')
@use('App\Support\Format')
@use('App\Support\Sync\SyncErrorCategory')
@use('Illuminate\Support\Js')

@section('content')
    @php
        $summary = $operations['summary'];
        $availability = fn (?bool $value): string => match ($value) {
            true => __('mypolka.stores.connection.available'),
            false => __('mypolka.stores.connection.notAvailable'),
            null => __('mypolka.stores.connection.unknown'),
        };

        $cards = [
            [
                'key' => 'last_success',
                'label' => __('mypolka.stores.operations.cards.last_success'),
                'value' => $summary['last_success'] ?: '—',
                'hint' => __('mypolka.stores.operations.cards.last_success_hint'),
                'icon' => 'check-circle',
            ],
            [
                'key' => 'failed',
                'label' => __('mypolka.stores.operations.cards.failed'),
                'value' => Format::number((int) $summary['failed_24h'] + (int) $summary['partial_24h']),
                'hint' => __('mypolka.stores.operations.cards.failed_hint'),
                'icon' => 'alert-triangle',
            ],
            [
                'key' => 'errors',
                'label' => __('mypolka.stores.operations.cards.errors'),
                'value' => Format::number((int) $summary['errors_count']),
                'hint' => __('mypolka.stores.operations.cards.errors_hint'),
                'icon' => 'bell',
            ],
            [
                'key' => 'duration',
                'label' => __('mypolka.stores.operations.cards.duration'),
                'value' => $summary['average_duration'] ?: '—',
                'hint' => __('mypolka.stores.operations.cards.duration_hint'),
                'icon' => 'time',
            ],
        ];

        $runTypeOptions = collect($operations['types'])->pluck('label', 'key')->all();
        $runStatusOptions = [
            SyncRun::STATUS_QUEUED => __('mypolka.sync.statuses.queued'),
            SyncRun::STATUS_RUNNING => __('mypolka.sync.statuses.running'),
            SyncRun::STATUS_SUCCESS => __('mypolka.sync.statuses.success'),
            SyncRun::STATUS_PARTIAL => __('mypolka.sync.statuses.partial'),
            SyncRun::STATUS_FAILED => __('mypolka.sync.statuses.failed'),
        ];
        $runModeOptions = [
            'manual' => __('mypolka.sync.modes.manual'),
            'initial' => __('mypolka.sync.modes.initial'),
            'incremental' => __('mypolka.sync.modes.incremental'),
            'reconciliation' => __('mypolka.sync.modes.reconciliation'),
        ];
        $errorCategoryOptions = collect(SyncErrorCategory::cases())
            ->mapWithKeys(fn (SyncErrorCategory $category): array => [$category->value => $category->label()])
            ->all();
    @endphp

    <x-common.page-breadcrumb page-title="mypolka.stores.operations.title" />

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">
                {{ __('mypolka.stores.operations.title') }}
            </h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                {{ $store->store_name }} · {{ __('mypolka.stores.operations.subtitle') }}
            </p>
        </div>
        <x-ui.button as="a" :href="route('stores.index')" variant="outline" size="sm">
            {{ __('mypolka.stores.operations.back') }}
        </x-ui.button>
    </div>

    <div class="space-y-6">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4" x-data="{ cards: {{ Js::from($cards) }} }">
            <template x-for="card in cards" :key="card.key">
                <x-cabinet.kpi-card />
            </template>
        </div>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
            <x-ui.card class="gap-4 rounded-2xl p-5 xl:col-span-2">
                <div>
                    <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                        {{ __('mypolka.stores.operations.diagnostics.title') }}
                    </h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        {{ __('mypolka.stores.operations.diagnostics.subtitle') }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <x-ui.badge variant="light" :color="$store->connectionStatusColor()" size="sm">
                        {{ $store->connectionStatusLabel() }}
                    </x-ui.badge>
                    @if ($store->ozon_company_name)
                        <span class="text-sm text-gray-600 dark:text-gray-300">{{ $store->ozon_company_name }}</span>
                    @endif
                    @if ($store->reviews_unavailable)
                        <x-ui.badge variant="light" color="warning" size="sm">
                            {{ __('mypolka.stores.connection.reviewsUnavailable') }}
                        </x-ui.badge>
                    @endif
                </div>

                @if ($store->connection_status === 'error' && $store->connection_error)
                    <p class="text-sm text-error-600 dark:text-error-500">{{ $store->connection_error }}</p>
                @endif

                <dl class="grid grid-cols-2 gap-x-6 gap-y-4 border-t border-gray-100 pt-4 text-sm sm:grid-cols-4 dark:border-gray-800">
                    <div>
                        <dt class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.stores.connection.subscription') }}</dt>
                        <dd class="mt-1 font-medium text-gray-700 dark:text-gray-300">{{ $summary['subscription'] ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.stores.connection.keyExpires') }}</dt>
                        <dd class="mt-1 font-medium {{ $summary['key_expired'] ? 'text-error-600 dark:text-error-500' : 'text-gray-700 dark:text-gray-300' }}">
                            {{ $summary['key_expires_at'] ?: '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.stores.connection.rolesChecked') }}</dt>
                        <dd class="mt-1 font-medium text-gray-700 dark:text-gray-300">{{ $summary['roles_checked_at'] ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.stores.connection.methodsCount') }}</dt>
                        <dd class="mt-1 font-medium text-gray-700 dark:text-gray-300">
                            {{ $summary['methods_count'] > 0 ? Format::number($summary['methods_count']) : '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.stores.connection.reviewRead') }}</dt>
                        <dd class="mt-1 font-medium {{ $summary['review_read'] === true ? 'text-success-600 dark:text-success-500' : 'text-gray-700 dark:text-gray-300' }}">
                            {{ $availability($summary['review_read']) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.stores.connection.reviewReply') }}</dt>
                        <dd class="mt-1 font-medium {{ $summary['review_reply'] === true ? 'text-success-600 dark:text-success-500' : 'text-gray-700 dark:text-gray-300' }}">
                            {{ $availability($summary['review_reply']) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.stores.connection.reviewsUnavailable') }}</dt>
                        <dd class="mt-1 font-medium text-gray-700 dark:text-gray-300">
                            {{ $summary['reviews_unavailable'] ? ($summary['reviews_unavailable_reason'] ?: __('mypolka.sync.error_categories.unknown')) : '—' }}
                        </dd>
                    </div>
                </dl>

                @if ($summary['key_expired'])
                    <p class="text-xs text-error-600 dark:text-error-500">{{ __('mypolka.stores.connection.keyExpired') }}</p>
                @endif
            </x-ui.card>

            <x-ui.card class="gap-4 rounded-2xl p-5">
                <div>
                    <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                        {{ __('mypolka.stores.operations.reconcile.title') }}
                    </h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        {{ __('mypolka.stores.operations.reconcile.subtitle') }}
                    </p>
                </div>

                <form method="POST" action="{{ route('stores.reconcile', $store) }}" class="flex flex-col gap-3">
                    @csrf
                    <label class="flex flex-col gap-1.5 text-sm">
                        <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.stores.operations.reconcile.type') }}</span>
                        <select name="type"
                            class="h-10 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-700 shadow-theme-xs focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300">
                            @foreach ($operations['types'] as $type)
                                <option value="{{ $type['key'] }}">{{ $type['label'] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <x-ui.button type="submit" size="sm" class="w-full">{{ __('mypolka.stores.operations.reconcile.button') }}</x-ui.button>
                </form>
            </x-ui.card>
        </div>

        <div>
            <div class="mb-4">
                <h2 class="text-lg font-semibold text-gray-800 dark:text-white/90">
                    {{ __('mypolka.stores.operations.runs.title') }}
                </h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    {{ __('mypolka.stores.operations.runs.subtitle') }}
                </p>
            </div>

            <x-cabinet.table-shell :endpoint="route('api.stores.operations.runs', $store)"
                :allowed-sorts="['type', 'mode', 'status', 'records', 'finished']"
                :filter-keys="['type', 'status', 'mode']"
                :allowed-filters="[
                    'type' => array_keys($runTypeOptions),
                    'status' => array_keys($runStatusOptions),
                    'mode' => array_keys($runModeOptions),
                ]"
                default-sort="finished" default-dir="desc" :skeleton-columns="7"
                :search-placeholder="__('mypolka.stores.operations.runs.search')"
                :empty-text="__('mypolka.stores.operations.runs.empty')" empty-icon="database">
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
                                        <span class="flex-1">{{ __('mypolka.stores.operations.filters.all_types') }}</span>
                                        <x-svg.check x-show="filters.type === ''" x-cloak class="size-4 text-brand-500 dark:text-brand-400" />
                                    </span>
                                </x-ui.dropdown-menu.item>
                            </div>

                            @foreach ($runTypeOptions as $value => $label)
                                <div x-on:click="setFilter('type', '{{ $value }}')">
                                    <x-ui.dropdown-menu.item class="p-0">
                                        <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                            <span class="flex-1">{{ $label }}</span>
                                            <x-svg.check x-show="filters.type === '{{ $value }}'" x-cloak class="size-4 text-brand-500 dark:text-brand-400" />
                                        </span>
                                    </x-ui.dropdown-menu.item>
                                </div>
                            @endforeach
                        </x-ui.dropdown-menu.content>
                    </x-ui.dropdown-menu>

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
                                        <span class="flex-1">{{ __('mypolka.stores.operations.filters.all_statuses') }}</span>
                                        <x-svg.check x-show="filters.status === ''" x-cloak class="size-4 text-brand-500 dark:text-brand-400" />
                                    </span>
                                </x-ui.dropdown-menu.item>
                            </div>

                            @foreach ($runStatusOptions as $value => $label)
                                <div x-on:click="setFilter('status', '{{ $value }}')">
                                    <x-ui.dropdown-menu.item class="p-0">
                                        <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                            <span class="flex-1">{{ $label }}</span>
                                            <x-svg.check x-show="filters.status === '{{ $value }}'" x-cloak class="size-4 text-brand-500 dark:text-brand-400" />
                                        </span>
                                    </x-ui.dropdown-menu.item>
                                </div>
                            @endforeach
                        </x-ui.dropdown-menu.content>
                    </x-ui.dropdown-menu>

                    <x-ui.dropdown-menu>
                        <x-ui.dropdown-menu.trigger as-child>
                            <x-ui.button variant="outline" size="sm" class="gap-2">
                                <span x-show="filters.mode" x-cloak class="size-1.5 rounded-full bg-brand-500"></span>
                                {{ __('mypolka.fields.mode') }}
                                <x-svg.chevron-down class="size-4" />
                            </x-ui.button>
                        </x-ui.dropdown-menu.trigger>

                        <x-ui.dropdown-menu.content class="w-56 p-2">
                            <div x-on:click="setFilter('mode', '')">
                                <x-ui.dropdown-menu.item class="p-0">
                                    <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                        <span class="flex-1">{{ __('mypolka.stores.operations.filters.all_modes') }}</span>
                                        <x-svg.check x-show="filters.mode === ''" x-cloak class="size-4 text-brand-500 dark:text-brand-400" />
                                    </span>
                                </x-ui.dropdown-menu.item>
                            </div>

                            @foreach ($runModeOptions as $value => $label)
                                <div x-on:click="setFilter('mode', '{{ $value }}')">
                                    <x-ui.dropdown-menu.item class="p-0">
                                        <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                            <span class="flex-1">{{ $label }}</span>
                                            <x-svg.check x-show="filters.mode === '{{ $value }}'" x-cloak class="size-4 text-brand-500 dark:text-brand-400" />
                                        </span>
                                    </x-ui.dropdown-menu.item>
                                </div>
                            @endforeach
                        </x-ui.dropdown-menu.content>
                    </x-ui.dropdown-menu>
                </x-slot:filters>

                <x-slot:head>
                    <tr>
                        <x-cabinet.sort-th :label="__('mypolka.stores.operations.runs.columns.type')" sort-key="type" />
                        <x-cabinet.sort-th :label="__('mypolka.stores.operations.runs.columns.mode')" sort-key="mode" />
                        <x-cabinet.sort-th :label="__('mypolka.stores.operations.runs.columns.status')" sort-key="status" />
                        <x-cabinet.sort-th :label="__('mypolka.stores.operations.runs.columns.records')" sort-key="records" align="end" />
                        <x-cabinet.sort-th :label="__('mypolka.stores.operations.runs.columns.duration')" align="end" />
                        <x-cabinet.sort-th :label="__('mypolka.stores.operations.runs.columns.finished')" sort-key="finished" />
                        <x-cabinet.sort-th :label="__('mypolka.stores.operations.runs.columns.actions')" align="end" />
                    </tr>
                </x-slot:head>

                <x-slot:rows>
                    <template x-for="row in rows" :key="row.id">
                        <tr class="align-top transition-colors hover:bg-gray-50/70 dark:hover:bg-white/[0.02]">
                            <td class="px-4 py-4">
                                <p class="text-sm font-medium text-gray-800 dark:text-white/90" x-text="row.type_label"></p>
                                <p class="mt-0.5 text-xs text-gray-400 dark:text-gray-500" x-text="'#' + row.id"></p>
                                <p x-show="row.error" x-cloak class="mt-1 line-clamp-2 max-w-xs text-xs text-error-600 dark:text-error-500" x-text="row.error"></p>
                                <div x-show="row.error_category" x-cloak class="mt-1.5">
                                    <span data-slot="badge" :class="row.error_category_badge_class" x-text="row.error_category"></span>
                                </div>
                            </td>
                            <td class="px-4 py-4 text-sm text-gray-600 dark:text-gray-300" x-text="row.mode_label"></td>
                            <td class="px-4 py-4">
                                <span data-slot="badge" :class="row.status_badge_class" x-text="row.status_label"></span>
                            </td>
                            <td class="px-4 py-4 text-end text-sm tabular-nums text-gray-600 dark:text-gray-300" x-text="row.records"></td>
                            <td class="px-4 py-4 text-end text-sm whitespace-nowrap text-gray-600 dark:text-gray-300" x-text="row.duration || '—'"></td>
                            <td class="px-4 py-4 text-sm whitespace-nowrap text-gray-500 dark:text-gray-400" x-text="row.finished_at || '—'"></td>
                            <td class="px-4 py-4 text-end">
                                <form method="POST" :action="row.retry_url" x-show="row.can_retry" x-cloak>
                                    @csrf
                                    <x-ui.button type="submit" variant="outline" size="xs">
                                        {{ __('mypolka.stores.operations.retry.button') }}
                                    </x-ui.button>
                                </form>
                                <span x-show="!row.can_retry" class="text-xs text-gray-400 dark:text-gray-500">—</span>
                            </td>
                        </tr>
                    </template>
                </x-slot:rows>
            </x-cabinet.table-shell>
        </div>

        <div>
            <div class="mb-4">
                <h2 class="text-lg font-semibold text-gray-800 dark:text-white/90">
                    {{ __('mypolka.stores.operations.errors.title') }}
                </h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    {{ __('mypolka.stores.operations.errors.subtitle') }}
                </p>
            </div>

            <x-cabinet.table-shell :endpoint="route('api.stores.operations.errors', $store)"
                :allowed-sorts="['category', 'method', 'code', 'occurred']"
                :filter-keys="['category', 'type']"
                :allowed-filters="[
                    'category' => array_keys($errorCategoryOptions),
                    'type' => array_keys($runTypeOptions),
                ]"
                default-sort="occurred" default-dir="desc" :skeleton-columns="5"
                :search-placeholder="__('mypolka.stores.operations.errors.search')"
                :empty-text="__('mypolka.stores.operations.errors.empty')" empty-icon="alert-triangle">
                <x-slot:filters>
                    <x-ui.dropdown-menu>
                        <x-ui.dropdown-menu.trigger as-child>
                            <x-ui.button variant="outline" size="sm" class="gap-2">
                                <span x-show="filters.category" x-cloak class="size-1.5 rounded-full bg-brand-500"></span>
                                {{ __('mypolka.fields.category') }}
                                <x-svg.chevron-down class="size-4" />
                            </x-ui.button>
                        </x-ui.dropdown-menu.trigger>

                        <x-ui.dropdown-menu.content class="w-64 p-2">
                            <div x-on:click="setFilter('category', '')">
                                <x-ui.dropdown-menu.item class="p-0">
                                    <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                        <span class="flex-1">{{ __('mypolka.stores.operations.filters.all_categories') }}</span>
                                        <x-svg.check x-show="filters.category === ''" x-cloak class="size-4 text-brand-500 dark:text-brand-400" />
                                    </span>
                                </x-ui.dropdown-menu.item>
                            </div>

                            @foreach ($errorCategoryOptions as $value => $label)
                                <div x-on:click="setFilter('category', '{{ $value }}')">
                                    <x-ui.dropdown-menu.item class="p-0">
                                        <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                            <span class="flex-1">{{ $label }}</span>
                                            <x-svg.check x-show="filters.category === '{{ $value }}'" x-cloak class="size-4 text-brand-500 dark:text-brand-400" />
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
                                        <span class="flex-1">{{ __('mypolka.stores.operations.filters.all_types') }}</span>
                                        <x-svg.check x-show="filters.type === ''" x-cloak class="size-4 text-brand-500 dark:text-brand-400" />
                                    </span>
                                </x-ui.dropdown-menu.item>
                            </div>

                            @foreach ($runTypeOptions as $value => $label)
                                <div x-on:click="setFilter('type', '{{ $value }}')">
                                    <x-ui.dropdown-menu.item class="p-0">
                                        <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                            <span class="flex-1">{{ $label }}</span>
                                            <x-svg.check x-show="filters.type === '{{ $value }}'" x-cloak class="size-4 text-brand-500 dark:text-brand-400" />
                                        </span>
                                    </x-ui.dropdown-menu.item>
                                </div>
                            @endforeach
                        </x-ui.dropdown-menu.content>
                    </x-ui.dropdown-menu>
                </x-slot:filters>

                <x-slot:head>
                    <tr>
                        <x-cabinet.sort-th :label="__('mypolka.stores.operations.errors.columns.category')" sort-key="category" />
                        <x-cabinet.sort-th :label="__('mypolka.stores.operations.errors.columns.method')" sort-key="method" />
                        <x-cabinet.sort-th :label="__('mypolka.stores.operations.errors.columns.code')" sort-key="code" />
                        <x-cabinet.sort-th :label="__('mypolka.stores.operations.errors.columns.error')" />
                        <x-cabinet.sort-th :label="__('mypolka.stores.operations.errors.columns.occurred')" sort-key="occurred" />
                    </tr>
                </x-slot:head>

                <x-slot:rows>
                    <template x-for="row in rows" :key="row.id">
                        <tr class="align-top transition-colors hover:bg-gray-50/70 dark:hover:bg-white/[0.02]">
                            <td class="px-4 py-4">
                                <span data-slot="badge" :class="row.category_badge_class" x-text="row.category"></span>
                            </td>
                            <td class="px-4 py-4">
                                <p class="text-sm text-gray-700 dark:text-gray-300" x-text="row.method"></p>
                                <p x-show="row.run_type" x-cloak class="mt-0.5 text-xs text-gray-400 dark:text-gray-500" x-text="row.run_type"></p>
                            </td>
                            <td class="px-4 py-4 text-sm text-gray-600 dark:text-gray-300" x-text="row.code || '—'"></td>
                            <td class="px-4 py-4 text-sm text-gray-600 dark:text-gray-300" x-text="row.message"></td>
                            <td class="px-4 py-4 text-sm whitespace-nowrap text-gray-500 dark:text-gray-400" x-text="row.occurred_at || '—'"></td>
                        </tr>
                    </template>
                </x-slot:rows>
            </x-cabinet.table-shell>
        </div>
    </div>
@endsection
