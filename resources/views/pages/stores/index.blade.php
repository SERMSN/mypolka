@extends('layouts.app')

@use('App\Support\Format')

@section('content')
    <x-common.page-breadcrumb page-title="mypolka.stores.title" />

    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">
                {{ __('mypolka.stores.title') }}
            </h1>
            <p class="mt-1 max-w-2xl text-sm text-gray-500 dark:text-gray-400">
                {{ __('mypolka.stores.subtitle') }}
            </p>
            <p class="mt-2 text-xs text-gray-400 dark:text-gray-500">
                @if ($storeLimit !== null)
                    {{ __('mypolka.stores.count', ['count' => Format::number($storeCount), 'limit' => Format::number($storeLimit)]) }}
                @else
                    {{ __('mypolka.stores.countUnlimited', ['count' => Format::number($storeCount)]) }}
                @endif
            </p>
            @if ($marketplaceLimit !== null)
                <p class="mt-1 text-xs text-gray-400 dark:text-gray-500">
                    {{ __('mypolka.stores.marketplaceCount', ['count' => Format::number($marketplaceCount), 'limit' => Format::number($marketplaceLimit)]) }}
                </p>
            @endif
        </div>

        <div class="flex flex-col items-start gap-2 sm:items-end">
            @if ($canCreate)
                <x-ui.button as="a" :href="route('stores.create')" class="gap-2">
                    <x-svg.plus class="size-4" />
                    {{ __('mypolka.stores.create') }}
                </x-ui.button>
            @else
                <x-ui.button type="button" variant="outline" disabled class="gap-2">
                    <x-svg.plus class="size-4" />
                    {{ __('mypolka.stores.create') }}
                </x-ui.button>
                <p class="text-xs text-warning-600 dark:text-warning-500">
                    {{ __('mypolka.stores.limitReached') }}
                </p>
            @endif
        </div>
    </div>

    @if ($stores->isEmpty())
        <x-ui.card class="items-center rounded-2xl p-10 text-center">
            <div class="flex size-14 items-center justify-center rounded-full bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-400">
                <x-svg.stores class="size-7" />
            </div>
            <h2 class="mt-4 text-lg font-semibold text-gray-800 dark:text-white/90">
                {{ __('mypolka.stores.empty') }}
            </h2>
            <p class="mt-1 max-w-sm text-sm text-gray-500 dark:text-gray-400">
                {{ __('mypolka.stores.emptyText') }}
            </p>
            @if ($canCreate)
                <x-ui.button as="a" :href="route('stores.create')" class="mt-5">
                    {{ __('mypolka.stores.create') }}
                </x-ui.button>
            @endif
        </x-ui.card>
    @else
        <div class="space-y-4">
            @foreach ($stores as $store)
                @php
                    $isActive = $activeStore?->id === $store->id;
                    $marketplaceConfig = $store->marketplace ? config('marketplaces.'.$store->marketplace) : null;
                    $initial = mb_strtoupper(mb_substr($store->store_name, 0, 1));
                    $syncRun = $store->latestSyncRun;
                @endphp

                <div class="relative overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3">
                    @if ($isActive)
                        <span class="absolute -start-px top-3 inline-flex h-8 items-center rounded-s-none rounded-e-full bg-brand-500 px-4 text-sm font-medium text-white shadow-theme-xs">
                            {{ __('mypolka.stores.active') }}
                        </span>
                    @endif

                    <div class="{{ $isActive ? 'px-5 pb-5 pt-12 sm:px-6 sm:pb-6 sm:pt-14' : 'p-5 sm:p-6' }}">
                        <div class="flex flex-col gap-5 xl:flex-row xl:items-start xl:justify-between">
                            <div class="flex min-w-0 items-start gap-4">
                                <span aria-hidden="true" class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-lg font-semibold text-brand-600 dark:bg-brand-500/15 dark:text-brand-400">
                                    {{ $initial }}
                                </span>

                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                        <h2 class="truncate text-base font-semibold text-gray-800 dark:text-white/90">
                                            {{ $store->store_name }}
                                        </h2>
                                        <span class="inline-flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                                            @if ($marketplaceConfig)
                                                <span class="size-1.5 shrink-0 rounded-full {{ $marketplaceConfig['dot_class'] }}"></span>
                                            @endif
                                            {{ $store->marketplaceLabel() }}
                                        </span>
                                    </div>

                                    <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-gray-500 dark:text-gray-400">
                                        <span>
                                            {{ __('mypolka.stores.orders') }}:
                                            <strong class="font-medium text-gray-700 dark:text-gray-300">{{ Format::number($store->orders_count ?? 0) }}</strong>
                                        </span>
                                        @if ($store->data_source === 'ozon' && $store->ozon_company_name)
                                            <span class="max-w-[260px] truncate">
                                                {{ __('mypolka.stores.connection.company') }}: {{ $store->ozon_company_name }}
                                            </span>
                                        @endif
                                        @if ($store->data_source === 'ozon')
                                            <span>
                                                {{ __('mypolka.stores.syncCatalog.lastSynced') }}:
                                                @if ($store->last_synced_at)
                                                    {{ Format::dateTime($store->last_synced_at) }}
                                                @else
                                                    {{ __('mypolka.stores.syncCatalog.neverSynced') }}
                                                @endif
                                            </span>
                                        @endif
                                    </div>

                                    @if ($store->connection_status === 'error' && $store->connection_error)
                                        <p class="mt-2 line-clamp-2 text-xs text-error-600 dark:text-error-500">
                                            {{ $store->connection_error }}
                                        </p>
                                    @endif

                                    @if ($store->performance_connection_status === 'error'
                                        && $store->performance_connection_error
                                        && $store->hasPerformanceCredentials())
                                        <p class="mt-1 line-clamp-2 text-xs text-error-600 dark:text-error-500">
                                            {{ __('mypolka.stores.performanceTitle') }}: {{ $store->performance_connection_error }}
                                        </p>
                                    @endif
                                </div>
                            </div>

                            @if ($store->data_source === 'ozon')
                                <div class="w-full shrink-0 xl:w-80">
                                    <div class="grid gap-2 rounded-xl border border-gray-100 bg-gray-50/70 p-3 text-xs dark:border-gray-800 dark:bg-white/[0.02]">
                                        <div class="flex items-center justify-between gap-4">
                                            <span class="text-gray-500 dark:text-gray-400">{{ __('mypolka.stores.status.connection') }}</span>
                                            <x-ui.badge variant="light" :color="$store->connectionStatusColor()" size="sm">
                                                {{ $store->connectionStatusLabel() }}
                                            </x-ui.badge>
                                        </div>

                                        @if ($store->hasPerformanceCredentials())
                                            <div class="flex items-center justify-between gap-4">
                                                <span class="text-gray-500 dark:text-gray-400">{{ __('mypolka.stores.status.performance') }}</span>
                                                <x-ui.badge variant="light" :color="$store->performanceConnectionStatusColor()" size="sm"
                                                    aria-label="{{ __('mypolka.stores.performanceTitle') }}: {{ $store->performanceConnectionStatusLabel() }}">
                                                    {{ $store->performanceConnectionStatusLabel() }}
                                                </x-ui.badge>
                                            </div>
                                        @endif

                                        @if ($syncRun)
                                            <div class="border-t border-gray-100 pt-2 dark:border-gray-800">
                                                <div class="flex items-center justify-between gap-4">
                                                    <span class="text-gray-500 dark:text-gray-400">{{ __('mypolka.stores.status.lastRun') }}</span>
                                                    <x-ui.badge variant="light" :color="$syncRun->statusColor()" size="sm">
                                                        {{ $syncRun->statusLabel() }}
                                                    </x-ui.badge>
                                                </div>
                                                <p class="mt-1 text-end text-[11px] leading-5 text-gray-400 dark:text-gray-500">
                                                    {{ $syncRun->typeLabel() }} · {{ $syncRun->modeLabel() }}
                                                    @if ($syncRun->records > 0)
                                                        · {{ __('mypolka.sync.records', ['count' => Format::number($syncRun->records)]) }}
                                                    @endif
                                                    @if ($syncRun->finished_at)
                                                        · {{ Format::dateTime($syncRun->finished_at) }}
                                                    @endif
                                                </p>
                                                @if ($syncRun->error)
                                                    <p class="mt-1 text-end text-[11px] leading-5 text-error-600 dark:text-error-500">
                                                        {{ $syncRun->error }}
                                                    </p>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endif
                        </div>

                        <div class="mt-5 flex flex-wrap items-center gap-2 border-t border-gray-100 pt-4 dark:border-gray-800">
                            @if ($isActive)
                                <x-ui.button as="a" :href="route('dashboard')" size="xs">
                                    <x-svg.arrow-right class="size-4" />
                                    {{ __('mypolka.stores.open') }}
                                </x-ui.button>
                            @else
                                <form method="POST" action="{{ route('stores.activate', $store) }}">
                                    @csrf
                                    <input type="hidden" name="redirect" value="{{ route('dashboard', absolute: false) }}" />
                                    <x-ui.button type="submit" size="xs">
                                        <x-svg.arrow-right class="size-4" />
                                        {{ __('mypolka.stores.open') }}
                                    </x-ui.button>
                                </form>
                            @endif

                            <x-ui.button as="a" :href="route('stores.edit', $store)" variant="outline" size="xs">
                                <x-svg.gear class="size-4" />
                                {{ __('mypolka.stores.settings') }}
                            </x-ui.button>

                            @if ($store->data_source === 'ozon')
                                <form method="POST" action="{{ route('stores.check', $store) }}">
                                    @csrf
                                    <x-ui.button type="submit" variant="outline" size="xs">
                                        <x-svg.check-circle class="size-4" />
                                        {{ __('mypolka.stores.connection.check') }}
                                    </x-ui.button>
                                </form>
                            @endif

                            @if ($store->data_source === 'ozon' && $store->connection_status === 'connected')
                                <form method="POST" action="{{ route('stores.sync-catalog', $store) }}">
                                    @csrf
                                    <x-ui.button type="submit" variant="outline" size="xs">
                                        <x-svg.refresh class="size-4" />
                                        {{ __('mypolka.stores.syncCatalog.button') }}
                                    </x-ui.button>
                                </form>
                            @endif

                            @if ($store->data_source === 'ozon')
                                <x-ui.button as="a" :href="route('stores.operations', $store)" variant="outline" size="xs">
                                    <x-svg.list class="size-4" />
                                    {{ __('mypolka.stores.operations.button') }}
                                </x-ui.button>
                            @endif

                            @if ($storeCount > 1)
                                <form method="POST" action="{{ route('stores.destroy', $store) }}" class="ms-auto"
                                    data-confirm="{{ __('mypolka.stores.deleteConfirm') }}" x-data
                                    x-on:submit="if (! confirm($el.dataset.confirm)) $event.preventDefault()">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.button type="submit" variant="ghost" size="xs"
                                        class="text-error-600 hover:bg-error-50 hover:text-error-700 dark:text-error-500 dark:hover:bg-error-500/10">
                                        <x-svg.trash-bin class="size-4" />
                                        {{ __('mypolka.stores.delete') }}
                                    </x-ui.button>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
@endsection
