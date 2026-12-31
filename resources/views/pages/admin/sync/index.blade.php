@extends('layouts.admin')

@use('App\Support\Format')
@use('Illuminate\Support\Js')

@section('page-title', __('mypolka.admin.nav.sync'))

@section('content')
    <nav class="mb-5 flex items-center gap-1.5 text-sm text-gray-500 dark:text-gray-400" aria-label="Breadcrumb">
        <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 dark:hover:text-gray-300">{{ __('mypolka.admin.badge') }}</a>
        <x-svg.chevron-right class="size-4" />
        <span class="font-medium text-gray-800 dark:text-white/90">{{ __('mypolka.admin.nav.sync') }}</span>
    </nav>

    <div class="mb-6">
        <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">{{ __('mypolka.admin.sync.title') }}</h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.sync.subtitle') }}</p>
        <p class="mt-2 text-xs text-gray-400 dark:text-gray-500">
            {{ __('mypolka.admin.sync.lastSuccess') }}:
            {{ $lastSuccessAt ? Format::dateTime($lastSuccessAt) : '—' }}
        </p>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4" x-data="{ cards: {{ Js::from($cards) }} }">
        <template x-for="card in cards" :key="card.key">
            <x-cabinet.kpi-card />
        </template>
    </div>

    <x-ui.card class="mt-6 rounded-2xl p-5 lg:p-6">
        <form method="GET" action="{{ route('admin.sync.index') }}"
            class="grid grid-cols-1 items-end gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,1.8fr)_repeat(3,minmax(0,1fr))_auto]">
            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="sync-store-search">{{ __('mypolka.admin.sync.filters.search') }}</x-ui.field.label>
                <x-ui.input id="sync-store-search" name="store_search" type="search" value="{{ $filters['store_search'] ?? '' }}"
                    placeholder="{{ __('mypolka.admin.sync.filters.searchPlaceholder') }}" />
            </x-ui.field>

            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="sync-connection">{{ __('mypolka.admin.sync.filters.connection') }}</x-ui.field.label>
                <select id="sync-connection" name="connection"
                    class="h-11 w-full rounded-[10px] border border-gray-300 bg-white px-3 text-sm text-gray-800 shadow-theme-xs outline-hidden focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    <option value="">{{ __('mypolka.admin.sync.filters.allConnections') }}</option>
                    @foreach (['connected', 'error', 'unchecked'] as $status)
                        <option value="{{ $status }}" @selected(($filters['connection'] ?? '') === $status)>
                            {{ __('mypolka.stores.connection.statuses.'.$status) }}
                        </option>
                    @endforeach
                </select>
            </x-ui.field>

            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="sync-run-status">{{ __('mypolka.admin.sync.filters.runStatus') }}</x-ui.field.label>
                <select id="sync-run-status" name="run_status"
                    class="h-11 w-full rounded-[10px] border border-gray-300 bg-white px-3 text-sm text-gray-800 shadow-theme-xs outline-hidden focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    <option value="">{{ __('mypolka.admin.sync.filters.allRunStatuses') }}</option>
                    @foreach (['queued', 'running', 'success', 'partial', 'failed'] as $status)
                        <option value="{{ $status }}" @selected(($filters['run_status'] ?? '') === $status)>
                            {{ __('mypolka.sync.statuses.'.$status) }}
                        </option>
                    @endforeach
                </select>
            </x-ui.field>

            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="sync-run-type">{{ __('mypolka.admin.sync.filters.runType') }}</x-ui.field.label>
                <select id="sync-run-type" name="run_type"
                    class="h-11 w-full rounded-[10px] border border-gray-300 bg-white px-3 text-sm text-gray-800 shadow-theme-xs outline-hidden focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    <option value="">{{ __('mypolka.admin.sync.filters.allRunTypes') }}</option>
                    @foreach ($runTypes as $type)
                        <option value="{{ $type }}" @selected(($filters['run_type'] ?? '') === $type)>
                            {{ __('mypolka.sync.types.'.$type) }}
                        </option>
                    @endforeach
                </select>
            </x-ui.field>

            <div class="flex items-center gap-2">
                <x-ui.button type="submit">{{ __('mypolka.admin.sync.filters.apply') }}</x-ui.button>
                <a href="{{ route('admin.sync.index') }}"
                    class="inline-flex h-10 items-center rounded-lg px-3 text-sm font-medium text-gray-600 hover:bg-gray-50 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white">
                    {{ __('mypolka.admin.sync.filters.reset') }}
                </a>
            </div>
        </form>
    </x-ui.card>

    <x-ui.card class="mt-6 overflow-hidden rounded-2xl">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-5 py-4 dark:border-gray-800">
            <div>
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">{{ __('mypolka.admin.sync.storesTitle') }}</h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.sync.storesHint') }}</p>
            </div>
            <a href="{{ route('admin.stores.index', ['marketplace' => 'ozon']) }}"
                class="text-sm font-medium text-brand-500 hover:text-brand-600 dark:text-brand-400 dark:hover:text-brand-300">
                {{ __('mypolka.admin.sync.openStores') }}
            </a>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-100 text-start text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.sync.table.store') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.sync.table.connection') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.sync.table.latestRun') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.sync.table.failed24h') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.sync.table.errors') }}</th>
                        <th class="px-5 py-3 text-end font-medium">{{ __('mypolka.admin.sync.table.actions') }}</th>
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
                                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                    {{ $store->user?->name ?? '—' }}
                                </p>
                            </td>
                            <td class="px-5 py-3.5">
                                <x-ui.badge variant="light" :color="$store->connectionStatusColor()" size="sm">
                                    {{ $store->connectionStatusLabel() }}
                                </x-ui.badge>
                            </td>
                            <td class="px-5 py-3.5">
                                @if ($store->latestSyncRun)
                                    <x-ui.badge variant="light" :color="$store->latestSyncRun->statusColor()" size="sm">
                                        {{ $store->latestSyncRun->statusLabel() }}
                                    </x-ui.badge>
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        {{ $store->latestSyncRun->finished_at ? Format::dateTime($store->latestSyncRun->finished_at) : '—' }}
                                    </p>
                                @else
                                    <span class="text-gray-400">—</span>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-gray-600 dark:text-gray-300">
                                {{ Format::number($store->failed_runs_24h) }}
                            </td>
                            <td class="px-5 py-3.5 text-gray-600 dark:text-gray-300">
                                {{ Format::number($store->errors_count) }}
                            </td>
                            <td class="px-5 py-3.5 text-end">
                                <a href="{{ route('admin.stores.show', $store) }}"
                                    class="inline-flex h-9 items-center rounded-lg border border-gray-300 px-3 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5">
                                    {{ __('mypolka.admin.sync.open') }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                                {{ __('mypolka.admin.sync.emptyStores') }}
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

    <x-ui.card class="mt-6 overflow-hidden rounded-2xl">
        <div class="border-b border-gray-100 px-5 py-4 dark:border-gray-800">
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">{{ __('mypolka.admin.sync.runsTitle') }}</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-100 text-start text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.sync.table.store') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.sync.table.type') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.sync.table.mode') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.sync.table.status') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.sync.table.records') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.sync.table.finished') }}</th>
                        <th class="px-5 py-3 text-end font-medium">{{ __('mypolka.admin.sync.table.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @forelse ($runs as $run)
                        <tr>
                            <td class="px-5 py-3.5">
                                @if ($run->seller)
                                    <a href="{{ route('admin.stores.show', $run->seller) }}"
                                        class="font-medium text-gray-800 hover:text-brand-500 dark:text-white/90 dark:hover:text-brand-400">
                                        {{ $run->seller->store_name }}
                                    </a>
                                    <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ $run->seller->user?->name }}</p>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-gray-600 dark:text-gray-300">{{ __('mypolka.sync.types.'.$run->type) }}</td>
                            <td class="px-5 py-3.5 text-gray-600 dark:text-gray-300">{{ __('mypolka.sync.modes.'.$run->mode) }}</td>
                            <td class="px-5 py-3.5">
                                <x-ui.badge variant="light" :color="$run->statusColor()" size="sm">
                                    {{ $run->statusLabel() }}
                                </x-ui.badge>
                                @if ($run->latestError)
                                    <p class="mt-1 max-w-64 truncate text-xs text-error-600 dark:text-error-400" title="{{ $run->latestError->message }}">
                                        {{ $run->latestError->message }}
                                    </p>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-gray-600 dark:text-gray-300">{{ Format::number($run->records) }}</td>
                            <td class="px-5 py-3.5 whitespace-nowrap text-gray-500 dark:text-gray-400">
                                {{ $run->finished_at ? Format::dateTime($run->finished_at) : '—' }}
                            </td>
                            <td class="px-5 py-3.5 text-end">
                                @if ($run->seller && in_array($run->status, [\App\Models\SyncRun::STATUS_FAILED, \App\Models\SyncRun::STATUS_PARTIAL], true))
                                    <form method="POST" action="{{ route('admin.stores.sync-runs.retry', [$run->seller, $run]) }}">
                                        @csrf
                                        <x-ui.button type="submit" variant="outline" size="xs">
                                            {{ __('mypolka.admin.sync.retry') }}
                                        </x-ui.button>
                                    </form>
                                @else
                                    <span class="text-gray-400">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                                {{ __('mypolka.admin.sync.emptyRuns') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($runs->hasPages())
            <div class="border-t border-gray-100 p-4 dark:border-gray-800">
                {{ $runs->links() }}
            </div>
        @endif
    </x-ui.card>

    <x-ui.card class="mt-6 overflow-hidden rounded-2xl">
        <div class="border-b border-gray-100 px-5 py-4 dark:border-gray-800">
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">{{ __('mypolka.admin.sync.errorsTitle') }}</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-100 text-start text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.sync.table.store') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.sync.table.category') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.sync.table.method') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.sync.table.message') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.sync.table.occurred') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @forelse ($errors as $error)
                        <tr>
                            <td class="px-5 py-3.5">
                                @if ($error->seller)
                                    <a href="{{ route('admin.stores.show', $error->seller) }}"
                                        class="font-medium text-gray-800 hover:text-brand-500 dark:text-white/90 dark:hover:text-brand-400">
                                        {{ $error->seller->store_name }}
                                    </a>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-5 py-3.5">
                                <x-ui.badge variant="light" :color="$error->categoryColor()" size="sm">
                                    {{ $error->categoryLabel() }}
                                </x-ui.badge>
                            </td>
                            <td class="px-5 py-3.5 text-gray-600 dark:text-gray-300">{{ $error->method ?: '—' }}</td>
                            <td class="max-w-md px-5 py-3.5 text-gray-600 dark:text-gray-300">{{ $error->message }}</td>
                            <td class="px-5 py-3.5 whitespace-nowrap text-gray-500 dark:text-gray-400">
                                {{ Format::dateTime($error->occurred_at) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                                {{ __('mypolka.admin.sync.emptyErrors') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($errors->hasPages())
            <div class="border-t border-gray-100 p-4 dark:border-gray-800">
                {{ $errors->links() }}
            </div>
        @endif
    </x-ui.card>
@endsection
