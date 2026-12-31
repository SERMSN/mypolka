@extends('layouts.admin')

@use('App\Support\Format')

@section('page-title', __('mypolka.admin.nav.users'))

@section('content')
    <nav class="mb-5 flex items-center gap-1.5 text-sm text-gray-500 dark:text-gray-400" aria-label="Breadcrumb">
        <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 dark:hover:text-gray-300">{{ __('mypolka.admin.badge') }}</a>
        <x-svg.chevron-right class="size-4" />
        <span class="font-medium text-gray-800 dark:text-white/90">{{ __('mypolka.admin.nav.users') }}</span>
    </nav>

    <div class="mb-6">
        <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">
            {{ __('mypolka.admin.users.title') }}
        </h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            {{ __('mypolka.admin.users.subtitle') }}
        </p>
    </div>

    <x-ui.card class="rounded-2xl p-5 lg:p-6">
        <form method="GET" action="{{ route('admin.users.index') }}"
            class="grid grid-cols-1 items-end gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,2.2fr)_repeat(4,minmax(0,1fr))_auto]">
            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="users-search">{{ __('mypolka.admin.users.filters.search') }}</x-ui.field.label>
                <x-ui.input id="users-search" name="search" type="search" value="{{ $filters['search'] ?? '' }}"
                    placeholder="{{ __('mypolka.admin.users.filters.searchPlaceholder') }}" />
            </x-ui.field>

            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="users-plan">{{ __('mypolka.admin.users.filters.plan') }}</x-ui.field.label>
                <select id="users-plan" name="plan"
                    class="h-11 w-full rounded-[10px] border border-gray-300 bg-white px-3 text-sm text-gray-800 shadow-theme-xs outline-hidden focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    <option value="">{{ __('mypolka.admin.users.filters.allPlans') }}</option>
                    @foreach ($plans as $plan)
                        <option value="{{ $plan->code }}" @selected(($filters['plan'] ?? '') === $plan->code)>
                            {{ $plan->localizedName() }}
                        </option>
                    @endforeach
                </select>
            </x-ui.field>

            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="users-status">{{ __('mypolka.admin.users.filters.status') }}</x-ui.field.label>
                <select id="users-status" name="status"
                    class="h-11 w-full rounded-[10px] border border-gray-300 bg-white px-3 text-sm text-gray-800 shadow-theme-xs outline-hidden focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    <option value="">{{ __('mypolka.admin.users.filters.allStatuses') }}</option>
                    @foreach (['active', 'trial', 'expired', 'none'] as $status)
                        <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>
                            {{ __('mypolka.subscription.statuses.'.$status) }}
                        </option>
                    @endforeach
                </select>
            </x-ui.field>

            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="users-marketplace">{{ __('mypolka.admin.users.filters.marketplace') }}</x-ui.field.label>
                <select id="users-marketplace" name="marketplace"
                    class="h-11 w-full rounded-[10px] border border-gray-300 bg-white px-3 text-sm text-gray-800 shadow-theme-xs outline-hidden focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    <option value="">{{ __('mypolka.admin.users.filters.allMarketplaces') }}</option>
                    @foreach ($marketplaces as $code => $marketplace)
                        <option value="{{ $code }}" @selected(($filters['marketplace'] ?? '') === $code)>
                            {{ __($marketplace['label']) }}
                        </option>
                    @endforeach
                </select>
            </x-ui.field>

            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="users-blocked">{{ __('mypolka.admin.users.filters.blocked') }}</x-ui.field.label>
                <select id="users-blocked" name="blocked"
                    class="h-11 w-full rounded-[10px] border border-gray-300 bg-white px-3 text-sm text-gray-800 shadow-theme-xs outline-hidden focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    <option value="">{{ __('mypolka.admin.users.filters.all') }}</option>
                    <option value="no" @selected(($filters['blocked'] ?? '') === 'no')>{{ __('mypolka.admin.users.filters.activeOnly') }}</option>
                    <option value="yes" @selected(($filters['blocked'] ?? '') === 'yes')>{{ __('mypolka.admin.users.filters.blockedOnly') }}</option>
                </select>
            </x-ui.field>

            <div class="flex items-center gap-2">
                <x-ui.button type="submit">{{ __('mypolka.admin.users.filters.apply') }}</x-ui.button>
                <a href="{{ route('admin.users.index') }}"
                    class="inline-flex h-10 items-center rounded-lg px-3 text-sm font-medium text-gray-600 hover:bg-gray-50 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white">
                    {{ __('mypolka.admin.users.filters.reset') }}
                </a>
            </div>
        </form>
    </x-ui.card>

    <x-ui.card class="mt-6 overflow-hidden rounded-2xl">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-100 text-start text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.users.table.user') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.users.table.phone') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.users.table.plan') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.users.table.status') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.users.table.stores') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.users.table.registered') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @forelse ($users as $user)
                        @php
                            $subscription = $user->subscription;
                            $subscriptionStatus = $subscription === null
                                ? 'none'
                                : ($subscription->ends_at->isPast()
                                    ? 'expired'
                                    : ($subscription->period === 'trial' ? 'trial' : 'active'));
                            $statusColor = match ($subscriptionStatus) {
                                'active' => 'success',
                                'trial' => 'info',
                                'expired' => 'warning',
                                default => 'gray',
                            };
                        @endphp
                        <tr class="align-middle">
                            <td class="px-5 py-3.5">
                                <div class="flex flex-wrap items-center gap-2">
                                    <a href="{{ route('admin.users.show', $user) }}"
                                        class="font-medium text-gray-800 hover:text-brand-500 dark:text-white/90 dark:hover:text-brand-400">
                                        {{ $user->name }}
                                    </a>
                                    @if ($user->isBlocked())
                                        <x-ui.badge variant="light" color="error" size="sm">
                                            {{ __('mypolka.admin.users.blockedBadge') }}
                                        </x-ui.badge>
                                    @endif
                                </div>
                                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ $user->email }}</p>
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap text-gray-600 dark:text-gray-300">
                                {{ $user->phone ?: '—' }}
                            </td>
                            <td class="px-5 py-3.5 text-gray-600 dark:text-gray-300">
                                {{ $subscription?->plan?->localizedName() ?? '—' }}
                            </td>
                            <td class="px-5 py-3.5">
                                <x-ui.badge variant="light" :color="$statusColor" size="sm">
                                    {{ __('mypolka.subscription.statuses.'.$subscriptionStatus) }}
                                </x-ui.badge>
                            </td>
                            <td class="px-5 py-3.5 text-gray-600 dark:text-gray-300">
                                {{ Format::number($user->stores_count) }}
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap text-gray-500 dark:text-gray-400">
                                {{ Format::dateTime($user->created_at) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                                {{ __('mypolka.admin.users.empty') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($users->hasPages())
            <div class="border-t border-gray-100 p-4 dark:border-gray-800">
                {{ $users->links() }}
            </div>
        @endif
    </x-ui.card>
@endsection
