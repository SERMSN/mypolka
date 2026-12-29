@extends('layouts.app')

@use('App\Support\Format')
@use('Illuminate\Support\Js')

@section('content')
    @php
        $summary = $operations['summary'];
        $cards = [
            [
                'key' => 'stores',
                'label' => __('mypolka.stores.operations_all.stores'),
                'value' => Format::number($summary['stores']),
                'hint' => __('mypolka.stores.operations_all.stores_hint'),
                'icon' => 'list',
                'tone' => null,
            ],
            [
                'key' => 'failed',
                'label' => __('mypolka.stores.operations.cards.failed'),
                'value' => Format::number($summary['failed_24h']),
                'hint' => __('mypolka.stores.operations.cards.failed_hint'),
                'icon' => 'alert-triangle',
                'tone' => $summary['failed_24h'] > 0 ? 'red' : null,
            ],
            [
                'key' => 'errors',
                'label' => __('mypolka.stores.operations.cards.errors'),
                'value' => Format::number($summary['errors_count']),
                'hint' => __('mypolka.stores.operations.cards.errors_hint'),
                'icon' => 'bell',
                'tone' => $summary['errors_count'] > 0 ? 'amber' : null,
            ],
            [
                'key' => 'last_success',
                'label' => __('mypolka.stores.operations.cards.last_success'),
                'value' => $summary['last_success'] ?: '—',
                'hint' => __('mypolka.stores.operations.cards.last_success_hint'),
                'icon' => 'check-circle',
                'tone' => null,
            ],
        ];
    @endphp

    <x-common.page-breadcrumb page-title="mypolka.nav.sync" />

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">
                {{ __('mypolka.nav.sync') }}
            </h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                {{ __('mypolka.stores.operations_all.subtitle') }}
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

        @if ($operations['stores'] === [])
            <x-ui.card class="items-center rounded-2xl p-10 text-center">
                <div class="flex size-14 items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                    <x-svg.time class="size-7" />
                </div>
                <h2 class="mt-4 text-lg font-semibold text-gray-800 dark:text-white/90">
                    {{ __('mypolka.stores.operations_all.empty_title') }}
                </h2>
                <p class="mt-1 max-w-sm text-sm text-gray-500 dark:text-gray-400">
                    {{ __('mypolka.stores.operations_all.empty_text') }}
                </p>
            </x-ui.card>
        @else
            <div class="space-y-6">
                @foreach ($operations['stores'] as $item)
                    <x-ui.card class="gap-5 rounded-2xl p-5">
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div class="flex min-w-0 items-start gap-3">
                                <span aria-hidden="true" class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-sm font-semibold text-brand-600 dark:bg-brand-500/15 dark:text-brand-400">
                                    {{ mb_strtoupper(mb_substr($item['name'], 0, 1)) }}
                                </span>
                                <div class="min-w-0">
                                    <h2 class="truncate text-base font-semibold text-gray-800 dark:text-white/90">
                                        {{ $item['name'] }}
                                    </h2>
                                    <div class="mt-1.5 flex flex-wrap items-center gap-2 text-xs">
                                        <x-ui.badge variant="light" :color="$item['connection_status_color']" size="sm">
                                            {{ $item['connection_status_label'] }}
                                        </x-ui.badge>
                                        @if ($item['performance_status_label'])
                                            <span class="text-gray-500 dark:text-gray-400">
                                                {{ __('mypolka.stores.operations_all.performance') }}:
                                                <span class="font-medium text-gray-700 dark:text-gray-300">{{ $item['performance_status_label'] }}</span>
                                            </span>
                                        @endif
                                        <span class="text-gray-500 dark:text-gray-400">
                                            {{ __('mypolka.stores.operations.cards.last_success') }}:
                                            <span class="font-medium text-gray-700 dark:text-gray-300">{{ $item['last_success'] ?: '—' }}</span>
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <x-ui.button as="a" :href="$item['stores_url']" variant="outline" size="xs">
                                    {{ __('mypolka.stores.operations_all.open_store') }}
                                </x-ui.button>
                                <x-ui.button as="a" :href="$item['operations_url']" variant="outline" size="xs">
                                    {{ __('mypolka.stores.operations_all.open_operations') }}
                                </x-ui.button>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-5 border-t border-gray-100 pt-5 lg:grid-cols-2 dark:border-gray-800">
                            <div>
                                <h3 class="text-sm font-semibold text-gray-800 dark:text-white/90">
                                    {{ __('mypolka.stores.operations.runs.title') }}
                                </h3>
                                @if ($item['runs'] === [])
                                    <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">
                                        {{ __('mypolka.stores.operations.runs.empty') }}
                                    </p>
                                @else
                                    <ul class="mt-3 divide-y divide-gray-100 dark:divide-gray-800">
                                        @foreach ($item['runs'] as $run)
                                            <li class="flex flex-wrap items-start justify-between gap-3 py-3 first:pt-0 last:pb-0">
                                                <div class="min-w-0">
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <span class="text-sm font-medium text-gray-800 dark:text-white/90">{{ $run['type_label'] }}</span>
                                                        <x-ui.badge variant="light" :color="$run['status_color']" size="sm">
                                                            {{ $run['status_label'] }}
                                                        </x-ui.badge>
                                                        <span class="text-xs text-gray-400">{{ $run['mode_label'] }}</span>
                                                    </div>
                                                    @if ($run['error'])
                                                        <p class="mt-1 line-clamp-2 text-xs text-error-600 dark:text-error-500">{{ $run['error'] }}</p>
                                                    @endif
                                                </div>
                                                <div class="shrink-0 text-end text-xs text-gray-500 dark:text-gray-400">
                                                    <div>{{ $run['finished_at'] ?? $run['started_at'] ?? '—' }}</div>
                                                    <div class="mt-0.5">{{ __('mypolka.stores.operations.runs.columns.records') }}: {{ $run['records'] }}</div>
                                                </div>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>

                            <div class="border-t border-gray-100 pt-5 lg:border-t-0 lg:border-s lg:pt-0 lg:ps-5 dark:border-gray-800">
                                <h3 class="text-sm font-semibold text-gray-800 dark:text-white/90">
                                    {{ __('mypolka.stores.operations.errors.title') }}
                                </h3>
                                @if ($item['errors'] === [])
                                    <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">
                                        {{ __('mypolka.stores.operations.errors.empty') }}
                                    </p>
                                @else
                                    <ul class="mt-3 divide-y divide-gray-100 dark:divide-gray-800">
                                        @foreach ($item['errors'] as $error)
                                            <li class="py-3 first:pt-0 last:pb-0">
                                                <div class="flex flex-wrap items-center justify-between gap-2">
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <x-ui.badge variant="light" :color="$error['category_color']" size="sm">
                                                            {{ $error['category'] }}
                                                        </x-ui.badge>
                                                        @if ($error['method'])
                                                            <code class="text-[11px] text-gray-500 dark:text-gray-400">{{ $error['method'] }}</code>
                                                        @endif
                                                        @if ($error['code'])
                                                            <span class="text-[11px] text-gray-400">HTTP {{ $error['code'] }}</span>
                                                        @endif
                                                    </div>
                                                    <span class="text-[11px] text-gray-400">{{ $error['occurred_at'] ?: '—' }}</span>
                                                </div>
                                                <p class="mt-1.5 line-clamp-2 text-xs text-gray-600 dark:text-gray-300">
                                                    {{ $error['message'] }}
                                                </p>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        </div>
                    </x-ui.card>
                @endforeach
            </div>
        @endif
    </div>
@endsection
