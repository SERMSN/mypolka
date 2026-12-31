@extends('layouts.admin')

@use('App\Support\Format')

@section('page-title', __('mypolka.admin.nav.stores'))

@section('content')
    <nav class="mb-5 flex items-center gap-1.5 text-sm text-gray-500 dark:text-gray-400" aria-label="Breadcrumb">
        <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 dark:hover:text-gray-300">{{ __('mypolka.admin.badge') }}</a>
        <x-svg.chevron-right class="size-4" />
        <span class="font-medium text-gray-800 dark:text-white/90">{{ __('mypolka.admin.nav.stores') }}</span>
    </nav>

    <div class="mb-6">
        <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">
            {{ __('mypolka.admin.stores.title') }}
        </h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            {{ __('mypolka.admin.stores.subtitle') }}
        </p>
    </div>

    <x-ui.card class="rounded-2xl p-5 lg:p-6">
        <form method="GET" action="{{ route('admin.stores.index') }}"
            class="grid grid-cols-1 items-end gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,2.2fr)_repeat(2,minmax(0,1fr))_auto]">
            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="stores-search">{{ __('mypolka.admin.stores.filters.search') }}</x-ui.field.label>
                <x-ui.input id="stores-search" name="search" type="search" value="{{ $filters['search'] ?? '' }}"
                    placeholder="{{ __('mypolka.admin.stores.filters.searchPlaceholder') }}" />
            </x-ui.field>

            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="stores-marketplace">{{ __('mypolka.admin.stores.filters.marketplace') }}</x-ui.field.label>
                <select id="stores-marketplace" name="marketplace"
                    class="h-11 w-full rounded-[10px] border border-gray-300 bg-white px-3 text-sm text-gray-800 shadow-theme-xs outline-hidden focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    <option value="">{{ __('mypolka.admin.stores.filters.allMarketplaces') }}</option>
                    @foreach ($marketplaces as $code => $marketplace)
                        <option value="{{ $code }}" @selected(($filters['marketplace'] ?? '') === $code)>
                            {{ __($marketplace['label']) }}
                        </option>
                    @endforeach
                </select>
            </x-ui.field>

            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="stores-connection">{{ __('mypolka.admin.stores.filters.connection') }}</x-ui.field.label>
                <select id="stores-connection" name="connection"
                    class="h-11 w-full rounded-[10px] border border-gray-300 bg-white px-3 text-sm text-gray-800 shadow-theme-xs outline-hidden focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    <option value="">{{ __('mypolka.admin.stores.filters.allConnections') }}</option>
                    @foreach (['connected', 'error', 'unchecked'] as $status)
                        <option value="{{ $status }}" @selected(($filters['connection'] ?? '') === $status)>
                            {{ __('mypolka.stores.connection.statuses.'.$status) }}
                        </option>
                    @endforeach
                </select>
            </x-ui.field>

            <div class="flex items-center gap-2">
                <x-ui.button type="submit">{{ __('mypolka.admin.stores.filters.apply') }}</x-ui.button>
                <a href="{{ route('admin.stores.index') }}"
                    class="inline-flex h-10 items-center rounded-lg px-3 text-sm font-medium text-gray-600 hover:bg-gray-50 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white">
                    {{ __('mypolka.admin.stores.filters.reset') }}
                </a>
            </div>
        </form>
    </x-ui.card>

    <x-ui.card class="mt-6 overflow-hidden rounded-2xl">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-100 text-start text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.stores.table.store') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.stores.table.owner') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.stores.table.marketplace') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.stores.table.connection') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.stores.table.orders') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.stores.table.products') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.stores.table.lastSync') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @forelse ($stores as $store)
                        <tr>
                            <td class="px-5 py-3.5">
                                <a href="{{ route('admin.stores.show', $store) }}"
                                    class="font-medium text-gray-800 hover:text-brand-500 dark:text-white/90 dark:hover:text-brand-400">
                                    {{ $store->store_name }}
                                </a>
                                @if ($store->ozon_company_name)
                                    <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ $store->ozon_company_name }}</p>
                                @endif
                            </td>
                            <td class="px-5 py-3.5">
                                @if ($store->user)
                                    <a href="{{ route('admin.users.show', $store->user) }}"
                                        class="font-medium text-gray-800 hover:text-brand-500 dark:text-white/90 dark:hover:text-brand-400">
                                        {{ $store->user->name }}
                                    </a>
                                    <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ $store->user->email }}</p>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-gray-600 dark:text-gray-300">{{ $store->marketplaceLabel() }}</td>
                            <td class="px-5 py-3.5">
                                <x-ui.badge variant="light" :color="$store->connectionStatusColor()" size="sm">
                                    {{ $store->connectionStatusLabel() }}
                                </x-ui.badge>
                            </td>
                            <td class="px-5 py-3.5 text-gray-600 dark:text-gray-300">{{ Format::number($store->orders_count) }}</td>
                            <td class="px-5 py-3.5 text-gray-600 dark:text-gray-300">{{ Format::number($store->products_count) }}</td>
                            <td class="px-5 py-3.5 whitespace-nowrap text-gray-500 dark:text-gray-400">
                                @php
                                    $lastSyncAt = $store->latestSyncRun?->finished_at ?? $store->latestSyncRun?->started_at;
                                @endphp
                                {{ $lastSyncAt ? Format::dateTime($lastSyncAt) : '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                                {{ __('mypolka.admin.stores.empty') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($stores->hasPages())
            <div class="border-t border-gray-100 p-4 dark:border-gray-800">
                {{ $stores->links() }}
            </div>
        @endif
    </x-ui.card>
@endsection
