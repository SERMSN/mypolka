@extends('layouts.admin')

@use('App\Support\Format')
@use('Illuminate\Support\Js')

@section('content')
    <nav class="mb-5 flex items-center gap-1.5 text-sm text-gray-500 dark:text-gray-400" aria-label="Breadcrumb">
        <span>{{ __('mypolka.admin.badge') }}</span>
        <x-svg.chevron-right class="size-4" />
        <span class="font-medium text-gray-800 dark:text-white/90">{{ __('mypolka.admin.nav.dashboard') }}</span>
    </nav>

    <div class="mb-6">
        <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">
            {{ __('mypolka.admin.dashboard.title') }}
        </h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            {{ __('mypolka.admin.dashboard.subtitle') }}
        </p>
    </div>

    <div class="space-y-6">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4" x-data="{ cards: {{ Js::from($cards) }} }">
            <template x-for="card in cards" :key="card.key">
                <x-cabinet.kpi-card />
            </template>
        </div>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
            <x-ui.card class="gap-4 rounded-2xl p-5 lg:p-6">
                <div>
                    <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                        {{ __('mypolka.admin.dashboard.recent_users') }}
                    </h2>
                </div>

                @if ($recentUsers->isEmpty())
                    <p class="py-6 text-sm text-gray-500 dark:text-gray-400">
                        {{ __('mypolka.admin.dashboard.empty_users') }}
                    </p>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead>
                                <tr class="border-y border-gray-100 text-start text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                                    <th class="py-2.5 pe-4 font-medium">{{ __('mypolka.admin.dashboard.columns.user') }}</th>
                                    <th class="px-4 py-2.5 font-medium">{{ __('mypolka.admin.dashboard.columns.email') }}</th>
                                    <th class="px-4 py-2.5 font-medium">{{ __('mypolka.admin.dashboard.columns.stores') }}</th>
                                    <th class="ps-4 py-2.5 font-medium">{{ __('mypolka.admin.dashboard.columns.registered') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @foreach ($recentUsers as $user)
                                    <tr>
                                        <td class="py-3 pe-4 font-medium text-gray-800 dark:text-white/90">{{ $user->name }}</td>
                                        <td class="px-4 py-3 text-gray-500 dark:text-gray-400">{{ $user->email }}</td>
                                        <td class="px-4 py-3 text-gray-700 dark:text-gray-300">{{ Format::number($user->stores_count) }}</td>
                                        <td class="ps-4 py-3 whitespace-nowrap text-gray-500 dark:text-gray-400">{{ Format::dateTime($user->created_at) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-ui.card>

            <x-ui.card class="gap-4 rounded-2xl p-5 lg:p-6">
                <div>
                    <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                        {{ __('mypolka.admin.dashboard.recent_actions') }}
                    </h2>
                </div>

                @if ($recentActions->isEmpty())
                    <p class="py-6 text-sm text-gray-500 dark:text-gray-400">
                        {{ __('mypolka.admin.dashboard.empty_actions') }}
                    </p>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead>
                                <tr class="border-y border-gray-100 text-start text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                                    <th class="py-2.5 pe-4 font-medium">{{ __('mypolka.admin.dashboard.columns.admin') }}</th>
                                    <th class="px-4 py-2.5 font-medium">{{ __('mypolka.admin.dashboard.columns.action') }}</th>
                                    <th class="ps-4 py-2.5 font-medium">{{ __('mypolka.admin.dashboard.columns.when') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @foreach ($recentActions as $action)
                                    <tr>
                                        <td class="py-3 pe-4 font-medium text-gray-800 dark:text-white/90">{{ $action->admin?->name ?? '—' }}</td>
                                        <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $action->actionLabel() }}</td>
                                        <td class="ps-4 py-3 whitespace-nowrap text-gray-500 dark:text-gray-400">{{ Format::dateTime($action->created_at) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-ui.card>
        </div>
    </div>
@endsection
