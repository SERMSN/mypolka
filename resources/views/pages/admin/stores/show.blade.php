@extends('layouts.admin')

@use('App\Support\Format')

@section('page-title', __('mypolka.admin.nav.stores'))

@section('content')
    <nav class="mb-5 flex flex-wrap items-center gap-1.5 text-sm text-gray-500 dark:text-gray-400" aria-label="Breadcrumb">
        <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 dark:hover:text-gray-300">{{ __('mypolka.admin.badge') }}</a>
        <x-svg.chevron-right class="size-4" />
        <a href="{{ route('admin.stores.index') }}" class="hover:text-gray-700 dark:hover:text-gray-300">{{ __('mypolka.admin.nav.stores') }}</a>
        <x-svg.chevron-right class="size-4" />
        <span class="font-medium text-gray-800 dark:text-white/90">{{ $store->store_name }}</span>
    </nav>

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">{{ $store->store_name }}</h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $store->marketplaceLabel() }}</p>
        </div>
        <a href="{{ route('admin.stores.index') }}" class="inline-flex h-10 items-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5">
            {{ __('mypolka.admin.stores.backToList') }}
        </a>
    </div>

    @php
        $dataSource = match ($store->data_source) {
            'ozon' => __('mypolka.admin.stores.dataSources.ozon'),
            'wb' => __('mypolka.admin.stores.dataSources.wb'),
            'demo' => __('mypolka.admin.stores.dataSources.demo'),
            default => $store->data_source ?: '—',
        };
        $lastSyncAt = $store->latestSyncRun?->finished_at ?? $store->latestSyncRun?->started_at;
        $summary = $operations['summary'] ?? null;
        $reviewReadLabel = $summary === null || $summary['review_read'] === null
            ? __('mypolka.admin.stores.connection.unknown')
            : ($summary['review_read']
                ? __('mypolka.admin.stores.connection.available')
                : __('mypolka.admin.stores.connection.unavailable'));
        $reviewReplyLabel = $summary === null || $summary['review_reply'] === null
            ? __('mypolka.admin.stores.connection.unknown')
            : ($summary['review_reply']
                ? __('mypolka.admin.stores.connection.available')
                : __('mypolka.admin.stores.connection.unavailable'));
    @endphp

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,0.95fr)_minmax(0,1.05fr)]">
        <x-ui.card class="gap-5 rounded-2xl p-5 lg:p-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                        {{ __('mypolka.admin.stores.profile.title') }}
                    </h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $store->marketplaceLabel() }}</p>
                </div>
                <x-ui.badge variant="light" :color="$store->connectionStatusColor()" size="sm">
                    {{ $store->connectionStatusLabel() }}
                </x-ui.badge>
            </div>

            <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.stores.profile.owner') }}</dt>
                    <dd class="mt-1">
                        @if ($store->user)
                            <a href="{{ route('admin.users.show', $store->user) }}"
                                class="font-medium text-brand-500 hover:text-brand-600 dark:text-brand-400 dark:hover:text-brand-300">
                                {{ $store->user->name }}
                            </a>
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $store->user->email }}</p>
                        @else
                            —
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.stores.profile.subscription') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">
                        {{ $store->user?->subscription?->plan?->localizedName() ?? '—' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.stores.profile.dataSource') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $dataSource }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.stores.profile.company') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $store->ozon_company_name ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.stores.profile.currency') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $store->currency_code ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.stores.profile.orders') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ Format::number($store->orders_count) }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.stores.profile.products') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ Format::number($store->products_count) }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.stores.profile.lastSync') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">
                        {{ $lastSyncAt ? Format::dateTime($lastSyncAt) : '—' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.stores.profile.checkedAt') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">
                        {{ $store->connection_checked_at ? Format::dateTime($store->connection_checked_at) : '—' }}
                    </dd>
                </div>
            </dl>

            @if ($store->connection_error)
                <div class="rounded-xl border border-error-200 bg-error-50 p-3 text-sm text-error-700 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-300">
                    {{ $store->connection_error }}
                </div>
            @endif
        </x-ui.card>

        <x-ui.card class="gap-5 rounded-2xl p-5 lg:p-6">
            <div>
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                    {{ __('mypolka.admin.stores.connection.title') }}
                </h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    {{ __('mypolka.admin.stores.connection.readOnlyHint') }}
                </p>
            </div>

            @if (! $isReal)
                <p class="rounded-xl border border-gray-200 bg-gray-50 p-4 text-sm text-gray-600 dark:border-gray-800 dark:bg-white/[0.03] dark:text-gray-300">
                    {{ __('mypolka.admin.stores.connection.unsupported') }}
                </p>
            @else
                <div class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                    @if ($isOzon)
                        <div>
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.stores.connection.clientId') }}</p>
                            <p class="mt-1 break-all font-medium text-gray-800 dark:text-white/90">{{ $store->client_id ?: '—' }}</p>
                        </div>
                        <div>
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.stores.connection.performanceClientId') }}</p>
                            <p class="mt-1 break-all font-medium text-gray-800 dark:text-white/90">{{ $store->performance_client_id ?: '—' }}</p>
                        </div>
                    @endif
                    <div class="sm:col-span-2">
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.stores.connection.apiKey') }}</p>
                        @if ($store->hasApiKey())
                            <div class="mt-1 flex items-start gap-2"
                                x-data="{ show: false, copied: false }">
                                <div class="flex min-w-0 flex-1 items-start gap-2 rounded-lg border border-gray-300 bg-gray-50 px-3 py-2.5 dark:border-gray-700 dark:bg-white/[0.03]">
                                    <x-svg.key class="mt-0.5 size-4 shrink-0 text-gray-500 dark:text-gray-400" />
                                    <span x-show="!show" class="font-mono text-sm leading-5 text-gray-800 dark:text-white/90">••••••••••••••••</span>
                                    <code x-show="show" x-ref="secret" x-cloak
                                        class="break-all font-mono text-sm leading-5 text-gray-800 dark:text-white/90">{{ $store->api_key }}</code>
                                </div>
                                <div class="flex shrink-0 items-center gap-1">
                                    <button type="button" x-on:click="show = !show"
                                        class="inline-flex size-9 items-center justify-center rounded-lg border border-gray-300 text-gray-500 transition hover:bg-gray-50 hover:text-gray-700 dark:border-gray-700 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white/90"
                                        aria-label="{{ __('mypolka.admin.stores.connection.show') }}"
                                        x-bind:aria-label="show ? {{ \Illuminate\Support\Js::from(__('mypolka.admin.stores.connection.hide')) }} : {{ \Illuminate\Support\Js::from(__('mypolka.admin.stores.connection.show')) }}">
                                        <x-svg.eye x-show="!show" class="size-4" />
                                        <x-svg.eye-close x-show="show" x-cloak class="size-4" />
                                    </button>
                                    <button type="button"
                                        x-on:click="navigator.clipboard.writeText($refs.secret.textContent).then(() => { copied = true; setTimeout(() => copied = false, 2000) })"
                                        class="inline-flex size-9 items-center justify-center rounded-lg border border-gray-300 text-gray-500 transition hover:bg-gray-50 hover:text-gray-700 dark:border-gray-700 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white/90"
                                        aria-label="{{ __('mypolka.admin.stores.connection.copy') }}"
                                        x-bind:aria-label="copied ? {{ \Illuminate\Support\Js::from(__('mypolka.admin.stores.connection.copied')) }} : {{ \Illuminate\Support\Js::from(__('mypolka.admin.stores.connection.copy')) }}">
                                        <x-svg.copy x-show="!copied" class="size-4" />
                                        <x-svg.check x-show="copied" x-cloak class="size-4 text-success-500" />
                                    </button>
                                </div>
                            </div>
                        @else
                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.stores.connection.notConfigured') }}</p>
                        @endif
                    </div>
                    @if ($isOzon)
                        <div class="sm:col-span-2">
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.stores.connection.performanceSecret') }}</p>
                        @if ($store->hasPerformanceClientSecret())
                            <div class="mt-1 flex items-start gap-2"
                                x-data="{ show: false, copied: false }">
                                <div class="flex min-w-0 flex-1 items-start gap-2 rounded-lg border border-gray-300 bg-gray-50 px-3 py-2.5 dark:border-gray-700 dark:bg-white/[0.03]">
                                    <x-svg.key class="mt-0.5 size-4 shrink-0 text-gray-500 dark:text-gray-400" />
                                    <span x-show="!show" class="font-mono text-sm leading-5 text-gray-800 dark:text-white/90">••••••••••••••••</span>
                                    <code x-show="show" x-ref="secret" x-cloak
                                        class="break-all font-mono text-sm leading-5 text-gray-800 dark:text-white/90">{{ $store->performance_client_secret }}</code>
                                </div>
                                <div class="flex shrink-0 items-center gap-1">
                                    <button type="button" x-on:click="show = !show"
                                        class="inline-flex size-9 items-center justify-center rounded-lg border border-gray-300 text-gray-500 transition hover:bg-gray-50 hover:text-gray-700 dark:border-gray-700 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white/90"
                                        aria-label="{{ __('mypolka.admin.stores.connection.show') }}"
                                        x-bind:aria-label="show ? {{ \Illuminate\Support\Js::from(__('mypolka.admin.stores.connection.hide')) }} : {{ \Illuminate\Support\Js::from(__('mypolka.admin.stores.connection.show')) }}">
                                        <x-svg.eye x-show="!show" class="size-4" />
                                        <x-svg.eye-close x-show="show" x-cloak class="size-4" />
                                    </button>
                                    <button type="button"
                                        x-on:click="navigator.clipboard.writeText($refs.secret.textContent).then(() => { copied = true; setTimeout(() => copied = false, 2000) })"
                                        class="inline-flex size-9 items-center justify-center rounded-lg border border-gray-300 text-gray-500 transition hover:bg-gray-50 hover:text-gray-700 dark:border-gray-700 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white/90"
                                        aria-label="{{ __('mypolka.admin.stores.connection.copy') }}"
                                        x-bind:aria-label="copied ? {{ \Illuminate\Support\Js::from(__('mypolka.admin.stores.connection.copied')) }} : {{ \Illuminate\Support\Js::from(__('mypolka.admin.stores.connection.copy')) }}">
                                        <x-svg.copy x-show="!copied" class="size-4" />
                                        <x-svg.check x-show="copied" x-cloak class="size-4 text-success-500" />
                                    </button>
                                </div>
                            </div>
                            @else
                                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.stores.connection.notConfigured') }}</p>
                            @endif
                        </div>
                    @endif
                </div>

                <div class="border-t border-gray-100 pt-5 dark:border-gray-800">
                    <h3 class="text-sm font-semibold text-gray-800 dark:text-white/90">
                        {{ __('mypolka.admin.stores.connection.diagnostics') }}
                    </h3>
                    <dl class="mt-3 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.stores.connection.lastSuccess') }}</dt>
                            <dd class="mt-1 text-gray-800 dark:text-white/90">{{ $summary['last_success'] ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.stores.connection.failed24h') }}</dt>
                            <dd class="mt-1 text-gray-800 dark:text-white/90">{{ $summary['failed_24h'] ?? 0 }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.stores.connection.partial24h') }}</dt>
                            <dd class="mt-1 text-gray-800 dark:text-white/90">{{ $summary['partial_24h'] ?? 0 }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.stores.connection.errorsCount') }}</dt>
                            <dd class="mt-1 text-gray-800 dark:text-white/90">{{ $summary['errors_count'] ?? 0 }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.stores.connection.keyExpiresAt') }}</dt>
                            <dd class="mt-1 text-gray-800 dark:text-white/90">
                                {{ $summary['key_expires_at'] ?? '—' }}
                                @if ($summary['key_expired'] ?? false)
                                    <x-ui.badge variant="light" color="error" size="sm" class="ms-1">{{ __('mypolka.admin.stores.connection.keyExpired') }}</x-ui.badge>
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.stores.connection.subscription') }}</dt>
                            <dd class="mt-1 text-gray-800 dark:text-white/90">{{ $summary['subscription'] ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.stores.connection.rolesCheckedAt') }}</dt>
                            <dd class="mt-1 text-gray-800 dark:text-white/90">{{ $summary['roles_checked_at'] ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.stores.connection.methodsCount') }}</dt>
                            <dd class="mt-1 text-gray-800 dark:text-white/90">{{ $summary['methods_count'] ?? 0 }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.stores.connection.reviewRead') }}</dt>
                            <dd class="mt-1 text-gray-800 dark:text-white/90">{{ $reviewReadLabel }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.stores.connection.reviewReply') }}</dt>
                            <dd class="mt-1 text-gray-800 dark:text-white/90">{{ $reviewReplyLabel }}</dd>
                        </div>
                    </dl>
                </div>

                <div class="flex flex-wrap items-center gap-2 border-t border-gray-100 pt-5 dark:border-gray-800">
                    <form method="POST" action="{{ route('admin.stores.check', $store) }}">
                        @csrf
                        <x-ui.button type="submit" variant="outline">
                            {{ __('mypolka.admin.stores.actions.check') }}
                        </x-ui.button>
                    </form>
                    <form method="POST" action="{{ route('admin.stores.sync-catalog', $store) }}">
                        @csrf
                        <x-ui.button type="submit" :disabled="$store->connection_status !== 'connected'">
                            {{ __('mypolka.admin.stores.actions.syncCatalog') }}
                        </x-ui.button>
                    </form>
                </div>

                @if ($operations !== null && ($operations['types'] ?? []) !== [])
                    <form method="POST" action="{{ route('admin.stores.reconcile', $store) }}"
                        class="flex flex-wrap items-end gap-3 border-t border-gray-100 pt-5 dark:border-gray-800">
                        @csrf
                        <x-ui.field class="min-w-48 flex-1 gap-1.5">
                            <x-ui.field.label for="reconcile-type">{{ __('mypolka.admin.stores.actions.reconcileType') }}</x-ui.field.label>
                            <select id="reconcile-type" name="type"
                                class="h-11 w-full rounded-[10px] border border-gray-300 bg-white px-3 text-sm text-gray-800 shadow-theme-xs outline-hidden focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                                @foreach ($operations['types'] as $type)
                                    <option value="{{ $type['key'] }}">{{ $type['label'] }}</option>
                                @endforeach
                            </select>
                        </x-ui.field>
                        <x-ui.button type="submit" variant="outline">
                            {{ __('mypolka.admin.stores.actions.reconcile') }}
                        </x-ui.button>
                    </form>
                @endif
            @endif
        </x-ui.card>
    </div>

    <x-ui.card class="mt-6 overflow-hidden rounded-2xl">
        <div class="border-b border-gray-100 px-5 py-4 dark:border-gray-800">
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                {{ __('mypolka.admin.stores.runs.title') }}
            </h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-100 text-start text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.stores.runs.type') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.stores.runs.mode') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.stores.runs.status') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.stores.runs.records') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.stores.runs.started') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.stores.runs.finished') }}</th>
                        <th class="px-5 py-3 text-end font-medium">{{ __('mypolka.admin.stores.runs.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @forelse ($runs as $run)
                        <tr>
                            <td class="px-5 py-3.5 font-medium text-gray-800 dark:text-white/90">
                                {{ __('mypolka.sync.types.'.$run->type) }}
                            </td>
                            <td class="px-5 py-3.5 text-gray-600 dark:text-gray-300">
                                {{ __('mypolka.sync.modes.'.$run->mode) }}
                            </td>
                            <td class="px-5 py-3.5">
                                <x-ui.badge variant="light" :color="$run->statusColor()" size="sm">
                                    {{ $run->statusLabel() }}
                                </x-ui.badge>
                            </td>
                            <td class="px-5 py-3.5 text-gray-600 dark:text-gray-300">{{ Format::number($run->records) }}</td>
                            <td class="px-5 py-3.5 whitespace-nowrap text-gray-500 dark:text-gray-400">
                                {{ $run->started_at ? Format::dateTime($run->started_at) : '—' }}
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap text-gray-500 dark:text-gray-400">
                                {{ $run->finished_at ? Format::dateTime($run->finished_at) : '—' }}
                            </td>
                            <td class="px-5 py-3.5 text-end">
                                @if ($isReal && in_array($run->status, [\App\Models\SyncRun::STATUS_FAILED, \App\Models\SyncRun::STATUS_PARTIAL], true))
                                    <form method="POST" action="{{ route('admin.stores.sync-runs.retry', [$store, $run]) }}">
                                        @csrf
                                        <x-ui.button type="submit" variant="outline" size="xs">
                                            {{ __('mypolka.admin.stores.actions.retry') }}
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
                                {{ __('mypolka.admin.stores.runs.empty') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    <x-ui.card class="mt-6 overflow-hidden rounded-2xl">
        <div class="border-b border-gray-100 px-5 py-4 dark:border-gray-800">
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                {{ __('mypolka.admin.stores.errors.title') }}
            </h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-100 text-start text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.stores.errors.occurred') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.stores.errors.category') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.stores.errors.method') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.stores.errors.message') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @forelse ($errors as $error)
                        <tr>
                            <td class="px-5 py-3.5 whitespace-nowrap text-gray-500 dark:text-gray-400">
                                {{ Format::dateTime($error->occurred_at) }}
                            </td>
                            <td class="px-5 py-3.5">
                                <x-ui.badge variant="light" :color="$error->categoryColor()" size="sm">
                                    {{ $error->categoryLabel() }}
                                </x-ui.badge>
                            </td>
                            <td class="px-5 py-3.5 text-gray-600 dark:text-gray-300">{{ $error->method ?: '—' }}</td>
                            <td class="max-w-md px-5 py-3.5 text-gray-600 dark:text-gray-300">{{ $error->message }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-5 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                                {{ __('mypolka.admin.stores.errors.empty') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>
@endsection
