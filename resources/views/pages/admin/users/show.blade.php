@extends('layouts.admin')

@use('App\Support\Format')

@section('page-title', __('mypolka.admin.nav.users'))

@section('content')
    <nav class="mb-5 flex flex-wrap items-center gap-1.5 text-sm text-gray-500 dark:text-gray-400" aria-label="Breadcrumb">
        <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 dark:hover:text-gray-300">{{ __('mypolka.admin.badge') }}</a>
        <x-svg.chevron-right class="size-4" />
        <a href="{{ route('admin.users.index') }}" class="hover:text-gray-700 dark:hover:text-gray-300">{{ __('mypolka.admin.nav.users') }}</a>
        <x-svg.chevron-right class="size-4" />
        <span class="font-medium text-gray-800 dark:text-white/90">{{ $user->name }}</span>
    </nav>

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">{{ $user->name }}</h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $user->email }}</p>
        </div>
        <a href="{{ route('admin.users.index') }}" class="inline-flex h-10 items-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5">
            {{ __('mypolka.admin.users.backToList') }}
        </a>
    </div>

    @php
        $statusColor = match ($subscriptionStatus) {
            'active' => 'success',
            'trial' => 'info',
            'expired' => 'warning',
            default => 'gray',
        };
    @endphp

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1.1fr)_minmax(0,0.9fr)]">
        <x-ui.card class="gap-5 rounded-2xl p-5 lg:p-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                        {{ __('mypolka.admin.users.profile.title') }}
                    </h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $user->email }}</p>
                </div>
                @if ($user->isBlocked())
                    <x-ui.badge variant="light" color="error" size="sm">
                        {{ __('mypolka.admin.users.blockedBadge') }}
                    </x-ui.badge>
                @endif
            </div>

            <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.users.profile.email') }}</dt>
                    <dd class="mt-1 break-all font-medium text-gray-800 dark:text-white/90">{{ $user->email }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.users.profile.phone') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $user->phone ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.users.profile.inn') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $user->inn ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.users.profile.registered') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ Format::dateTime($user->created_at) }}</dd>
                </div>
                @if ($user->isBlocked())
                    <div class="sm:col-span-2">
                        <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.users.profile.blockedAt') }}</dt>
                        <dd class="mt-1 font-medium text-error-600 dark:text-error-400">{{ Format::dateTime($user->blocked_at) }}</dd>
                    </div>
                @endif
            </dl>

            <div class="border-t border-gray-100 pt-5 dark:border-gray-800">
                <div class="flex flex-wrap items-center gap-2">
                    @if ($user->isBlocked())
                        <form method="POST" action="{{ route('admin.users.unblock', $user) }}">
                            @csrf
                            <x-ui.button type="submit" variant="outline">
                                {{ __('mypolka.admin.users.actions.unblock') }}
                            </x-ui.button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('admin.users.block', $user) }}"
                            onsubmit="return confirm('{{ addslashes(__('mypolka.admin.users.actions.blockConfirm')) }}')">
                            @csrf
                            <x-ui.button type="submit" variant="destructive">
                                {{ __('mypolka.admin.users.actions.block') }}
                            </x-ui.button>
                        </form>
                        @if (auth('admin')->user()?->hasPermission('admin.users.impersonate'))
                            <form method="POST" action="{{ route('admin.users.impersonate', $user) }}"
                                onsubmit="return confirm('{{ addslashes(__('mypolka.admin.impersonation.confirm')) }}')">
                                @csrf
                                <x-ui.button type="submit" variant="outline">
                                    {{ __('mypolka.admin.impersonation.start') }}
                                </x-ui.button>
                            </form>
                        @endif
                    @endif
                </div>
            </div>
        </x-ui.card>

        <x-ui.card class="gap-5 rounded-2xl p-5 lg:p-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                        {{ __('mypolka.admin.users.subscription.title') }}
                    </h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        {{ $subscription?->plan?->localizedName() ?? __('mypolka.admin.users.subscription.noPlan') }}
                    </p>
                    <a href="{{ route('admin.subscriptions.show', $user) }}"
                        class="mt-2 inline-flex text-sm font-medium text-brand-500 hover:text-brand-600 dark:text-brand-400 dark:hover:text-brand-300">
                        {{ __('mypolka.admin.users.subscription.manage') }}
                    </a>
                </div>
                <x-ui.badge variant="light" :color="$statusColor" size="sm">
                    {{ __('mypolka.subscription.statuses.'.$subscriptionStatus) }}
                </x-ui.badge>
            </div>

            <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.users.subscription.until') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">
                        {{ $subscription?->ends_at?->isoFormat('ll') ?? '—' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.users.subscription.days') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $subscriptionDaysRemaining }}</dd>
                </div>
            </dl>

            <div class="border-t border-gray-100 pt-5 dark:border-gray-800">
                <h3 class="text-sm font-semibold text-gray-800 dark:text-white/90">
                    {{ __('mypolka.admin.users.usage.title') }}
                </h3>
                <div class="mt-3 space-y-2 text-sm text-gray-600 dark:text-gray-300">
                    <div class="flex items-center justify-between gap-3">
                        <span>{{ __('mypolka.admin.users.usage.stores') }}</span>
                        <span class="font-medium text-gray-800 dark:text-white/90">
                            {{ $storeCount }} / {{ $storeLimit ?? '∞' }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <span>{{ __('mypolka.admin.users.usage.marketplaces') }}</span>
                        <span class="font-medium text-gray-800 dark:text-white/90">
                            {{ $marketplaceCount }} / {{ $marketplaceLimit ?? '∞' }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <span>{{ __('mypolka.admin.users.usage.products') }}</span>
                        <span class="font-medium text-gray-800 dark:text-white/90">
                            @if ($productAccess->limit === null)
                                {{ __('mypolka.admin.users.usage.unlimited') }}
                            @else
                                {{ $productAccess->allowedCount() }} / {{ $productAccess->limit }}
                            @endif
                        </span>
                    </div>
                </div>
            </div>

            <div class="border-t border-gray-100 pt-5 dark:border-gray-800">
                <h3 class="text-sm font-semibold text-gray-800 dark:text-white/90">
                    {{ __('mypolka.admin.users.limits.title') }}
                </h3>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                    {{ __('mypolka.admin.users.limits.storeLimitHint') }}
                </p>
                <form method="POST" action="{{ route('admin.users.store-limit', $user) }}" class="mt-3 flex flex-wrap items-end gap-3">
                    @csrf
                    @method('PATCH')
                    <x-ui.field class="min-w-40 flex-1 gap-1.5">
                        <x-ui.field.label for="store_limit">{{ __('mypolka.admin.users.limits.storeLimit') }}</x-ui.field.label>
                        <x-ui.input id="store_limit" name="store_limit" type="number" min="0" max="100000"
                            value="{{ old('store_limit', $user->store_limit) }}"
                            placeholder="{{ __('mypolka.admin.users.limits.storeLimitPlaceholder') }}" />
                    </x-ui.field>
                    <x-ui.button type="submit">{{ __('mypolka.admin.users.limits.save') }}</x-ui.button>
                </form>
            </div>
        </x-ui.card>
    </div>

    <x-ui.card class="mt-6 overflow-hidden rounded-2xl">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-5 py-4 dark:border-gray-800">
            <div>
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                    {{ __('mypolka.admin.users.stores.title') }}
                </h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ Format::number($stores->count()) }}</p>
            </div>
            <a href="{{ route('admin.stores.index', ['search' => $user->email]) }}"
                class="text-sm font-medium text-brand-500 hover:text-brand-600 dark:text-brand-400 dark:hover:text-brand-300">
                {{ __('mypolka.admin.users.stores.findInStores') }}
            </a>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-100 text-start text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.users.stores.store') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.users.stores.marketplace') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.users.stores.connection') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.users.stores.orders') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.users.stores.products') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.users.stores.lastSync') }}</th>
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
                            <td colspan="6" class="px-5 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                                {{ __('mypolka.admin.users.stores.empty') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>
@endsection
