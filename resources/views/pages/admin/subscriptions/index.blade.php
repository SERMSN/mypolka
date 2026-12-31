@extends('layouts.admin')

@use('App\Support\Format')

@section('page-title', __('mypolka.admin.nav.subscriptions'))

@section('content')
    <nav class="mb-5 flex items-center gap-1.5 text-sm text-gray-500 dark:text-gray-400" aria-label="Breadcrumb">
        <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 dark:hover:text-gray-300">{{ __('mypolka.admin.badge') }}</a>
        <x-svg.chevron-right class="size-4" />
        <span class="font-medium text-gray-800 dark:text-white/90">{{ __('mypolka.admin.nav.subscriptions') }}</span>
    </nav>

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">{{ __('mypolka.admin.subscriptions.title') }}</h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.subscriptions.subtitle') }}</p>
        </div>
        <a href="{{ route('admin.users.index') }}"
            class="inline-flex h-10 items-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5">
            {{ __('mypolka.admin.subscriptions.toUsers') }}
        </a>
    </div>

    <x-ui.card class="rounded-2xl p-5 lg:p-6">
        <form method="GET" action="{{ route('admin.subscriptions.index') }}"
            class="grid grid-cols-1 items-end gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,2.2fr)_repeat(3,minmax(0,1fr))_auto]">
            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="subscriptions-search">{{ __('mypolka.admin.subscriptions.filters.search') }}</x-ui.field.label>
                <x-ui.input id="subscriptions-search" name="search" type="search" value="{{ $filters['search'] ?? '' }}"
                    placeholder="{{ __('mypolka.admin.subscriptions.filters.searchPlaceholder') }}" />
            </x-ui.field>

            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="subscriptions-plan">{{ __('mypolka.admin.subscriptions.filters.plan') }}</x-ui.field.label>
                <select id="subscriptions-plan" name="plan"
                    class="h-11 w-full rounded-[10px] border border-gray-300 bg-white px-3 text-sm text-gray-800 shadow-theme-xs outline-hidden focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    <option value="">{{ __('mypolka.admin.subscriptions.filters.allPlans') }}</option>
                    @foreach ($plans as $plan)
                        <option value="{{ $plan->code }}" @selected(($filters['plan'] ?? '') === $plan->code)>
                            {{ $plan->localizedName() }}
                        </option>
                    @endforeach
                </select>
            </x-ui.field>

            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="subscriptions-status">{{ __('mypolka.admin.subscriptions.filters.status') }}</x-ui.field.label>
                <select id="subscriptions-status" name="status"
                    class="h-11 w-full rounded-[10px] border border-gray-300 bg-white px-3 text-sm text-gray-800 shadow-theme-xs outline-hidden focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    <option value="">{{ __('mypolka.admin.subscriptions.filters.allStatuses') }}</option>
                    @foreach (['active', 'trial', 'expiring', 'expired'] as $status)
                        <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>
                            {{ __('mypolka.admin.subscriptions.statuses.'.$status) }}
                        </option>
                    @endforeach
                </select>
            </x-ui.field>

            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="subscriptions-source">{{ __('mypolka.admin.subscriptions.filters.source') }}</x-ui.field.label>
                <select id="subscriptions-source" name="source"
                    class="h-11 w-full rounded-[10px] border border-gray-300 bg-white px-3 text-sm text-gray-800 shadow-theme-xs outline-hidden focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    <option value="">{{ __('mypolka.admin.subscriptions.filters.allSources') }}</option>
                    @foreach (['manual', 'registration', 'existing_account'] as $source)
                        <option value="{{ $source }}" @selected(($filters['source'] ?? '') === $source)>
                            {{ __('mypolka.admin.subscriptions.sources.'.$source) }}
                        </option>
                    @endforeach
                </select>
            </x-ui.field>

            <div class="flex items-center gap-2">
                <x-ui.button type="submit">{{ __('mypolka.admin.subscriptions.filters.apply') }}</x-ui.button>
                <a href="{{ route('admin.subscriptions.index') }}"
                    class="inline-flex h-10 items-center rounded-lg px-3 text-sm font-medium text-gray-600 hover:bg-gray-50 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white">
                    {{ __('mypolka.admin.subscriptions.filters.reset') }}
                </a>
            </div>
        </form>
    </x-ui.card>

    <x-ui.card class="mt-6 overflow-hidden rounded-2xl">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-100 text-start text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.subscriptions.table.user') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.subscriptions.table.plan') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.subscriptions.table.period') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.subscriptions.table.status') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.subscriptions.table.source') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.subscriptions.table.endsAt') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.subscriptions.table.days') }}</th>
                        <th class="px-5 py-3 text-end font-medium">{{ __('mypolka.admin.subscriptions.table.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @forelse ($subscriptions as $subscription)
                        @php
                            $isExpired = $subscription->ends_at->isPast();
                            $isTrial = $subscription->period === \App\Services\Subscriptions\SubscriptionService::PERIOD_TRIAL;
                            $status = $isExpired ? 'expired' : ($isTrial ? 'trial' : 'active');
                            $statusColor = match ($status) {
                                'active' => 'success',
                                'trial' => 'info',
                                'expired' => 'warning',
                                default => 'gray',
                            };
                            $isExpiring = ! $isExpired && $subscription->ends_at->lte(now()->addDays(7));
                            $days = $isExpired
                                ? 0
                                : max(0, (int) ceil(now()->diffInSeconds($subscription->ends_at, false) / 86400));
                        @endphp
                        <tr>
                            <td class="px-5 py-3.5">
                                @if ($subscription->user)
                                    <a href="{{ route('admin.subscriptions.show', $subscription->user) }}"
                                        class="font-medium text-gray-800 hover:text-brand-500 dark:text-white/90 dark:hover:text-brand-400">
                                        {{ $subscription->user->name }}
                                    </a>
                                    <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ $subscription->user->email }}</p>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-gray-600 dark:text-gray-300">{{ $subscription->plan?->localizedName() ?? '—' }}</td>
                            <td class="px-5 py-3.5 text-gray-600 dark:text-gray-300">{{ __('mypolka.admin.subscriptions.periods.'.$subscription->period) }}</td>
                            <td class="px-5 py-3.5">
                                <div class="flex flex-wrap gap-1.5">
                                    <x-ui.badge variant="light" :color="$statusColor" size="sm">
                                        {{ __('mypolka.subscription.statuses.'.$status) }}
                                    </x-ui.badge>
                                    @if ($isExpiring)
                                        <x-ui.badge variant="light" color="warning" size="sm">
                                            {{ __('mypolka.admin.subscriptions.expiringBadge') }}
                                        </x-ui.badge>
                                    @endif
                                </div>
                            </td>
                            <td class="px-5 py-3.5 text-gray-600 dark:text-gray-300">{{ __('mypolka.admin.subscriptions.sources.'.$subscription->source) }}</td>
                            <td class="px-5 py-3.5 whitespace-nowrap text-gray-500 dark:text-gray-400">{{ Format::dateTime($subscription->ends_at) }}</td>
                            <td class="px-5 py-3.5 text-gray-600 dark:text-gray-300">{{ $days }}</td>
                            <td class="px-5 py-3.5 text-end">
                                <a href="{{ route('admin.subscriptions.show', $subscription->user) }}"
                                    class="inline-flex h-9 items-center rounded-lg border border-gray-300 px-3 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5">
                                    {{ __('mypolka.admin.subscriptions.open') }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-5 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                                {{ __('mypolka.admin.subscriptions.empty') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($subscriptions->hasPages())
            <div class="border-t border-gray-100 p-4 dark:border-gray-800">
                {{ $subscriptions->links() }}
            </div>
        @endif
    </x-ui.card>
@endsection
