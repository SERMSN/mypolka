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
        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($stores as $store)
                @php
                    $isActive = $activeStore?->id === $store->id;
                    $marketplaceConfig = $store->marketplace ? config('marketplaces.'.$store->marketplace) : null;
                    $initial = mb_strtoupper(mb_substr($store->store_name, 0, 1));
                @endphp
                <div class="flex flex-col rounded-2xl border bg-white p-5 dark:bg-white/3 {{ $isActive ? 'border-brand-300 ring-2 ring-brand-500/10 dark:border-brand-500/40' : 'border-gray-200 dark:border-gray-800' }}">
                    <div class="flex items-start gap-3">
                        <span aria-hidden="true" class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-lg font-semibold text-brand-600 dark:bg-brand-500/15 dark:text-brand-400">
                            {{ $initial }}
                        </span>

                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="truncate text-sm font-semibold text-gray-800 dark:text-white/90">
                                    {{ $store->store_name }}
                                </h2>
                                @if ($isActive)
                                    <x-ui.badge variant="light" color="success" size="sm">
                                        {{ __('mypolka.stores.active') }}
                                    </x-ui.badge>
                                @endif
                            </div>
                            <p class="mt-1 flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                                @if ($marketplaceConfig)
                                    <span class="size-1.5 shrink-0 rounded-full {{ $marketplaceConfig['dot_class'] }}"></span>
                                @endif
                                <span>{{ $store->marketplaceLabel() }}</span>
                            </p>
                            <p class="mt-2 text-xs text-gray-400 dark:text-gray-500">
                                {{ __('mypolka.stores.orders') }}: {{ Format::number($store->orders_count ?? 0) }}
                            </p>
                            @if ($store->data_source === 'ozon')
                                <div class="mt-2 flex flex-wrap items-center gap-2">
                                    <x-ui.badge variant="light" :color="$store->connectionStatusColor()" size="sm">
                                        {{ $store->connectionStatusLabel() }}
                                    </x-ui.badge>
                                    @if ($store->ozon_company_name)
                                        <span class="truncate text-xs text-gray-500 dark:text-gray-400">
                                            {{ $store->ozon_company_name }}
                                        </span>
                                    @endif
                                    @if ($store->hasPerformanceCredentials())
                                        <x-ui.badge variant="light" :color="$store->performanceConnectionStatusColor()" size="sm">
                                            {{ __('mypolka.stores.performanceTitle') }}: {{ $store->performanceConnectionStatusLabel() }}
                                        </x-ui.badge>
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
                                <p class="mt-1 text-xs text-gray-400 dark:text-gray-500">
                                    @if ($store->last_synced_at)
                                        {{ __('mypolka.stores.syncCatalog.lastSynced') }}:
                                        {{ Format::dateTime($store->last_synced_at) }}
                                    @else
                                        {{ __('mypolka.stores.syncCatalog.neverSynced') }}
                                    @endif
                                </p>
                                @php($syncRun = $store->latestSyncRun)
                                @if ($syncRun)
                                    <div class="mt-2 flex flex-wrap items-center gap-2">
                                        <x-ui.badge variant="light" :color="$syncRun->statusColor()" size="sm">
                                            {{ $syncRun->statusLabel() }}
                                        </x-ui.badge>
                                        <span class="text-xs text-gray-500 dark:text-gray-400">
                                            {{ $syncRun->typeLabel() }} · {{ $syncRun->modeLabel() }}
                                            @if ($syncRun->records > 0)
                                                · {{ __('mypolka.sync.records', ['count' => Format::number($syncRun->records)]) }}
                                            @endif
                                        </span>
                                    </div>
                                    @if ($syncRun->finished_at)
                                        <p class="mt-1 text-xs text-gray-400 dark:text-gray-500">
                                            {{ Format::dateTime($syncRun->finished_at) }}
                                        </p>
                                    @endif
                                    @if ($syncRun->error)
                                        <p class="mt-1 line-clamp-2 text-xs text-error-600 dark:text-error-500">
                                            {{ $syncRun->error }}
                                        </p>
                                    @endif
                                @endif
                            @endif
                        </div>
                    </div>

                    <div class="mt-5 flex flex-wrap items-center gap-2 border-t border-gray-100 pt-4 dark:border-gray-800">
                        @if ($isActive)
                            <x-ui.button as="a" :href="route('dashboard')" variant="outline" size="xs">
                                {{ __('mypolka.stores.open') }}
                            </x-ui.button>
                        @else
                            <form method="POST" action="{{ route('stores.activate', $store) }}">
                                @csrf
                                <input type="hidden" name="redirect" value="{{ route('dashboard', absolute: false) }}" />
                                <x-ui.button type="submit" size="xs">
                                    {{ __('mypolka.stores.open') }}
                                </x-ui.button>
                            </form>
                        @endif

                        <x-ui.button as="a" :href="route('stores.edit', $store)" variant="outline" size="xs">
                            {{ __('mypolka.stores.settings') }}
                        </x-ui.button>

                        @if ($store->data_source === 'ozon')
                            <form method="POST" action="{{ route('stores.check', $store) }}">
                                @csrf
                                <x-ui.button type="submit" variant="outline" size="xs">
                                    {{ __('mypolka.stores.connection.check') }}
                                </x-ui.button>
                            </form>
                        @endif

                        @if ($store->data_source === 'ozon' && $store->connection_status === 'connected')
                            <form method="POST" action="{{ route('stores.sync-catalog', $store) }}">
                                @csrf
                                <x-ui.button type="submit" variant="outline" size="xs">
                                    {{ __('mypolka.stores.syncCatalog.button') }}
                                </x-ui.button>
                            </form>
                        @endif
                        @if ($store->data_source === 'ozon')
                            <x-ui.button as="a" :href="route('stores.operations', $store)" variant="outline" size="xs">
                                {{ __('mypolka.stores.operations.button') }}
                            </x-ui.button>
                        @endif

                        @if ($storeCount > 1)
                            <form method="POST" action="{{ route('stores.destroy', $store) }}"
                                data-confirm="{{ __('mypolka.stores.deleteConfirm') }}" x-data
                                x-on:submit="if (! confirm($el.dataset.confirm)) $event.preventDefault()">
                                @csrf
                                @method('DELETE')
                                <x-ui.button type="submit" variant="ghost" size="xs"
                                    class="text-error-600 hover:bg-error-50 hover:text-error-700 dark:text-error-500 dark:hover:bg-error-500/10">
                                    {{ __('mypolka.stores.delete') }}
                                </x-ui.button>
                            </form>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif
@endsection
