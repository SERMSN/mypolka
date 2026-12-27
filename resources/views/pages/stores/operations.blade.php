@extends('layouts.app')

@use('App\Support\Format')

@section('content')
    @php
        $summary = $operations['summary'];
        $availability = fn (?bool $value): string => match ($value) {
            true => __('mypolka.stores.connection.available'),
            false => __('mypolka.stores.connection.notAvailable'),
            null => __('mypolka.stores.connection.unknown'),
        };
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
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.button as="a" :href="route('stores.index')" variant="outline" size="sm">
                {{ __('mypolka.stores.operations.back') }}
            </x-ui.button>
            <x-ui.button as="a" :href="route('stores.edit', $store)" variant="outline" size="sm">
                {{ __('mypolka.stores.settings') }}
            </x-ui.button>
        </div>
    </div>

    <div class="space-y-6">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ([
                ['key' => 'last_success', 'value' => $summary['last_success'] ?: '—'],
                ['key' => 'failed', 'value' => Format::number((int) $summary['failed_24h'] + (int) $summary['partial_24h'])],
                ['key' => 'errors', 'value' => Format::number((int) $summary['errors_count'])],
                ['key' => 'duration', 'value' => $summary['average_duration'] ?: '—'],
            ] as $card)
                <x-ui.card class="gap-2 rounded-2xl p-5">
                    <p class="text-xs text-gray-500 dark:text-gray-400">
                        {{ __('mypolka.stores.operations.cards.'.$card['key']) }}
                    </p>
                    <p class="text-lg font-bold tabular-nums text-gray-800 dark:text-white/90">
                        {{ $card['value'] }}
                    </p>
                    <p class="text-[11px] leading-4 text-gray-500 dark:text-gray-400">
                        {{ __('mypolka.stores.operations.cards.'.$card['key'].'_hint') }}
                    </p>
                </x-ui.card>
            @endforeach
        </div>

        <x-ui.card class="gap-4 rounded-2xl p-5">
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
            <form method="POST" action="{{ route('stores.reconcile', $store) }}" class="flex flex-wrap items-end gap-3">
                @csrf
                <label class="flex min-w-52 flex-1 flex-col gap-1.5 text-sm">
                    <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.stores.operations.reconcile.type') }}</span>
                    <select name="type"
                        class="h-10 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-700 shadow-theme-xs focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300">
                        @foreach ($operations['types'] as $type)
                            <option value="{{ $type['key'] }}">{{ $type['label'] }}</option>
                        @endforeach
                    </select>
                </label>
                <x-ui.button type="submit" size="sm">{{ __('mypolka.stores.operations.reconcile.button') }}</x-ui.button>
            </form>
        </x-ui.card>

        <x-ui.card class="gap-4 rounded-2xl p-5">
            <div>
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                    {{ __('mypolka.stores.operations.runs.title') }}
                </h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    {{ __('mypolka.stores.operations.runs.subtitle') }}
                </p>
            </div>

            @if ($operations['runs'] === [])
                <p class="rounded-xl border border-dashed border-gray-200 px-4 py-8 text-center text-sm text-gray-400 dark:border-gray-800 dark:text-gray-500">
                    {{ __('mypolka.stores.operations.runs.empty') }}
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-100 text-sm dark:divide-gray-800">
                        <thead>
                            <tr class="text-start text-xs text-gray-400 uppercase dark:text-gray-500">
                                <th class="px-3 py-2 text-start font-medium">{{ __('mypolka.stores.operations.runs.columns.type') }}</th>
                                <th class="px-3 py-2 text-start font-medium">{{ __('mypolka.stores.operations.runs.columns.mode') }}</th>
                                <th class="px-3 py-2 text-start font-medium">{{ __('mypolka.stores.operations.runs.columns.status') }}</th>
                                <th class="px-3 py-2 text-end font-medium">{{ __('mypolka.stores.operations.runs.columns.records') }}</th>
                                <th class="px-3 py-2 text-end font-medium">{{ __('mypolka.stores.operations.runs.columns.duration') }}</th>
                                <th class="px-3 py-2 text-start font-medium">{{ __('mypolka.stores.operations.runs.columns.finished') }}</th>
                                <th class="px-3 py-2 text-end font-medium">{{ __('mypolka.stores.operations.runs.columns.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($operations['runs'] as $run)
                                <tr class="align-top">
                                    <td class="px-3 py-3">
                                        <p class="font-medium text-gray-800 dark:text-white/90">{{ $run['type_label'] }}</p>
                                        @if ($run['error'])
                                            <p class="mt-1 max-w-sm text-xs text-error-600 dark:text-error-500">{{ $run['error'] }}</p>
                                        @endif
                                        @if ($run['error_category'])
                                            <div class="mt-1">
                                                <x-ui.badge variant="light" :color="$run['error_category_color']" size="sm">
                                                    {{ $run['error_category'] }}
                                                </x-ui.badge>
                                            </div>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 text-gray-600 dark:text-gray-300">{{ $run['mode_label'] }}</td>
                                    <td class="px-3 py-3">
                                        <x-ui.badge variant="light" :color="$run['status_color']" size="sm">
                                            {{ $run['status_label'] }}
                                        </x-ui.badge>
                                    </td>
                                    <td class="px-3 py-3 text-end tabular-nums text-gray-600 dark:text-gray-300">{{ $run['records'] }}</td>
                                    <td class="px-3 py-3 text-end whitespace-nowrap text-gray-600 dark:text-gray-300">{{ $run['duration'] ?: '—' }}</td>
                                    <td class="px-3 py-3 whitespace-nowrap text-gray-500 dark:text-gray-400">{{ $run['finished_at'] ?: '—' }}</td>
                                    <td class="px-3 py-3 text-end">
                                        @if ($run['can_retry'])
                                            <form method="POST" action="{{ $run['retry_url'] }}">
                                                @csrf
                                                <x-ui.button type="submit" variant="outline" size="xs">
                                                    {{ __('mypolka.stores.operations.retry.button') }}
                                                </x-ui.button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.card>

        <x-ui.card class="gap-4 rounded-2xl p-5">
            <div>
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                    {{ __('mypolka.stores.operations.errors.title') }}
                </h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    {{ __('mypolka.stores.operations.errors.subtitle') }}
                </p>
            </div>

            @if ($operations['errors'] === [])
                <p class="rounded-xl border border-dashed border-gray-200 px-4 py-8 text-center text-sm text-gray-400 dark:border-gray-800 dark:text-gray-500">
                    {{ __('mypolka.stores.operations.errors.empty') }}
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-100 text-sm dark:divide-gray-800">
                        <thead>
                            <tr class="text-start text-xs text-gray-400 uppercase dark:text-gray-500">
                                <th class="px-3 py-2 text-start font-medium">{{ __('mypolka.stores.operations.errors.columns.category') }}</th>
                                <th class="px-3 py-2 text-start font-medium">{{ __('mypolka.stores.operations.errors.columns.method') }}</th>
                                <th class="px-3 py-2 text-start font-medium">{{ __('mypolka.stores.operations.errors.columns.code') }}</th>
                                <th class="px-3 py-2 text-start font-medium">{{ __('mypolka.stores.operations.errors.columns.error') }}</th>
                                <th class="px-3 py-2 text-start font-medium">{{ __('mypolka.stores.operations.errors.columns.occurred') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($operations['errors'] as $error)
                                <tr class="align-top">
                                    <td class="px-3 py-3">
                                        <x-ui.badge variant="light" :color="$error['category_color']" size="sm">
                                            {{ $error['category'] }}
                                        </x-ui.badge>
                                    </td>
                                    <td class="px-3 py-3">
                                        <p class="text-gray-700 dark:text-gray-300">{{ $error['method'] }}</p>
                                        @if ($error['run_type'])
                                            <p class="mt-0.5 text-xs text-gray-400 dark:text-gray-500">{{ $error['run_type'] }}</p>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 text-gray-600 dark:text-gray-300">{{ $error['code'] ?: '—' }}</td>
                                    <td class="px-3 py-3 text-gray-600 dark:text-gray-300">{{ $error['message'] }}</td>
                                    <td class="px-3 py-3 whitespace-nowrap text-gray-500 dark:text-gray-400">{{ $error['occurred_at'] ?: '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.card>
    </div>
@endsection
