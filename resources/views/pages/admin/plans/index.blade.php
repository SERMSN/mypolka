@extends('layouts.admin')

@use('App\Support\Format')

@section('page-title', __('mypolka.admin.nav.plans'))

@section('content')
    <nav class="mb-5 flex items-center gap-1.5 text-sm text-gray-500 dark:text-gray-400" aria-label="Breadcrumb">
        <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 dark:hover:text-gray-300">{{ __('mypolka.admin.badge') }}</a>
        <x-svg.chevron-right class="size-4" />
        <span class="font-medium text-gray-800 dark:text-white/90">{{ __('mypolka.admin.nav.plans') }}</span>
    </nav>

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">{{ __('mypolka.admin.plans.title') }}</h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.plans.subtitle') }}</p>
        </div>
        <a href="{{ route('admin.plans.create') }}"
            class="inline-flex h-10 items-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white shadow-theme-xs transition hover:bg-brand-600">
            {{ __('mypolka.admin.plans.create') }}
        </a>
    </div>

    <x-ui.card class="rounded-2xl p-5 lg:p-6">
        <form method="GET" action="{{ route('admin.plans.index') }}" class="flex flex-wrap items-end gap-3">
            <x-ui.field class="min-w-64 flex-1 gap-1.5">
                <x-ui.field.label for="plans-search">{{ __('mypolka.admin.plans.search') }}</x-ui.field.label>
                <x-ui.input id="plans-search" name="search" type="search" value="{{ $filters['search'] ?? '' }}"
                    placeholder="{{ __('mypolka.admin.plans.searchPlaceholder') }}" />
            </x-ui.field>
            <x-ui.button type="submit">{{ __('mypolka.admin.plans.find') }}</x-ui.button>
            <a href="{{ route('admin.plans.index') }}"
                class="inline-flex h-10 items-center rounded-lg px-3 text-sm font-medium text-gray-600 hover:bg-gray-50 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white">
                {{ __('mypolka.admin.plans.reset') }}
            </a>
        </form>
    </x-ui.card>

    <x-ui.card class="mt-6 overflow-hidden rounded-2xl">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-100 text-start text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.plans.table.order') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.plans.table.plan') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.plans.table.price') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.plans.table.limits') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.plans.table.subscriptions') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.plans.table.status') }}</th>
                        <th class="px-5 py-3 text-end font-medium">{{ __('mypolka.admin.plans.table.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @forelse ($plans as $plan)
                        <tr>
                            <td class="px-5 py-3.5 text-gray-500 dark:text-gray-400">{{ $plan->sort_order }}</td>
                            <td class="px-5 py-3.5">
                                <p class="font-medium text-gray-800 dark:text-white/90">{{ $plan->localizedName() }}</p>
                                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ $plan->code }}</p>
                            </td>
                            <td class="px-5 py-3.5 font-medium text-gray-800 dark:text-white/90">
                                {{ Format::currency($plan->price_monthly) }}
                            </td>
                            <td class="px-5 py-3.5 text-xs leading-5 text-gray-600 dark:text-gray-300">
                                <div>{{ __('mypolka.admin.plans.limits.stores') }}: {{ $plan->max_stores }}</div>
                                <div>{{ __('mypolka.admin.plans.limits.marketplaces') }}: {{ $plan->max_marketplaces }}</div>
                                <div>
                                    {{ __('mypolka.admin.plans.limits.products') }}:
                                    {{ $plan->max_products !== null ? $plan->max_products : __('mypolka.admin.plans.helpers.unlimited') }}
                                </div>
                            </td>
                            <td class="px-5 py-3.5 text-gray-600 dark:text-gray-300">{{ Format::number($plan->subscriptions_count) }}</td>
                            <td class="px-5 py-3.5">
                                <div class="flex flex-wrap gap-1.5">
                                    <x-ui.badge variant="light" :color="$plan->is_active ? 'success' : 'gray'" size="sm">
                                        {{ $plan->is_active ? __('mypolka.admin.plans.statuses.active') : __('mypolka.admin.plans.statuses.inactive') }}
                                    </x-ui.badge>
                                    <x-ui.badge variant="light" :color="$plan->is_public ? 'info' : 'gray'" size="sm">
                                        {{ $plan->is_public ? __('mypolka.admin.plans.statuses.public') : __('mypolka.admin.plans.statuses.hidden') }}
                                    </x-ui.badge>
                                </div>
                            </td>
                            <td class="px-5 py-3.5">
                                <div class="flex items-center justify-end gap-2">
                                    <a href="{{ route('admin.plans.edit', $plan) }}"
                                        class="inline-flex h-9 items-center rounded-lg border border-gray-300 px-3 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5">
                                        {{ __('mypolka.admin.plans.edit') }}
                                    </a>
                                    @php
                                        $protected = in_array($plan->code, ['trial', (string) config('subscription.existing_account_plan')], true);
                                    @endphp
                                    @if (! $protected && $plan->subscriptions_count === 0)
                                        <form method="POST" action="{{ route('admin.plans.destroy', $plan) }}"
                                            onsubmit="return confirm('{{ addslashes(__('mypolka.admin.plans.deleteConfirm')) }}')">
                                            @csrf
                                            @method('DELETE')
                                            <x-ui.button type="submit" variant="ghost" size="xs" class="text-error-600 hover:text-error-700 dark:text-error-400">
                                                {{ __('mypolka.admin.plans.delete') }}
                                            </x-ui.button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                                {{ __('mypolka.admin.plans.empty') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($plans->hasPages())
            <div class="border-t border-gray-100 p-4 dark:border-gray-800">
                {{ $plans->links() }}
            </div>
        @endif
    </x-ui.card>
@endsection
