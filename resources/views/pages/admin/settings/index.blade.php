@extends('layouts.admin')

@section('page-title', __('mypolka.admin.nav.settings'))

@section('content')
    <nav class="mb-5 flex items-center gap-1.5 text-sm text-gray-500 dark:text-gray-400" aria-label="Breadcrumb">
        <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 dark:hover:text-gray-300">{{ __('mypolka.admin.badge') }}</a>
        <x-svg.chevron-right class="size-4" />
        <span class="font-medium text-gray-800 dark:text-white/90">{{ __('mypolka.admin.nav.settings') }}</span>
    </nav>

    <div class="mb-6">
        <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">{{ __('mypolka.admin.settings.title') }}</h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.settings.subtitle') }}</p>
    </div>

    <x-ui.card class="rounded-2xl p-5 lg:p-6">
        <form method="GET" action="{{ route('admin.settings.index') }}" class="flex flex-wrap items-end gap-3">
            <x-ui.field class="min-w-64 flex-1 gap-1.5">
                <x-ui.field.label for="settings-search">{{ __('mypolka.admin.settings.search') }}</x-ui.field.label>
                <x-ui.input id="settings-search" name="search" type="search" value="{{ $filters['search'] ?? '' }}"
                    placeholder="{{ __('mypolka.admin.settings.searchPlaceholder') }}" />
            </x-ui.field>
            <x-ui.button type="submit">{{ __('mypolka.admin.settings.find') }}</x-ui.button>
            <a href="{{ route('admin.settings.index') }}"
                class="inline-flex h-10 items-center rounded-lg px-3 text-sm font-medium text-gray-600 hover:bg-gray-50 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white">
                {{ __('mypolka.admin.settings.resetSearch') }}
            </a>
        </form>
    </x-ui.card>

    @if (($filters['search'] ?? '') !== '')
        <x-ui.card class="mt-6 overflow-hidden rounded-2xl">
            <div class="border-b border-gray-100 px-5 py-4 dark:border-gray-800">
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                    {{ __('mypolka.admin.settings.searchResults', ['count' => $results->count()]) }}
                </h2>
            </div>

            @if ($results->isEmpty())
                <p class="px-5 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                    {{ __('mypolka.admin.settings.noResults') }}
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-100 text-start text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                                <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.settings.table.group') }}</th>
                                <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.settings.table.setting') }}</th>
                                <th class="px-5 py-3 text-end font-medium">{{ __('mypolka.admin.settings.table.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($results as $result)
                                <tr>
                                    <td class="px-5 py-3.5 text-gray-600 dark:text-gray-300">{{ $result['groupLabel'] }}</td>
                                    <td class="px-5 py-3.5">
                                        <p class="font-medium text-gray-800 dark:text-white/90">{{ $result['label'] }}</p>
                                        <p class="mt-0.5 font-mono text-[11px] text-gray-400">{{ $result['key'] }}</p>
                                    </td>
                                    <td class="px-5 py-3.5 text-end">
                                        <a href="{{ route('admin.settings.show', $result['group']) }}#setting-{{ $result['id'] }}"
                                            class="inline-flex h-9 items-center rounded-lg border border-gray-300 px-3 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5">
                                            {{ __('mypolka.admin.settings.open') }}
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.card>
    @endif

    <div class="mt-6 grid grid-cols-1 gap-4 md:grid-cols-2 2xl:grid-cols-3">
        @foreach ($groups as $group)
            <x-ui.card class="gap-4 rounded-2xl p-5 lg:p-6">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">{{ $group['label'] }}</h2>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $group['description'] }}</p>
                    </div>
                    <span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-600 dark:bg-white/5 dark:text-gray-300">
                        {{ $group['count'] }}
                    </span>
                </div>
                <a href="{{ route('admin.settings.show', $group['code']) }}"
                    class="inline-flex h-10 items-center justify-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5">
                    {{ __('mypolka.admin.settings.openGroup') }}
                </a>
            </x-ui.card>
        @endforeach
    </div>
@endsection
