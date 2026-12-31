@extends('layouts.admin')

@use('App\Support\Format')

@section('page-title', __('mypolka.admin.nav.admins'))

@section('content')
    <nav class="mb-5 flex items-center gap-1.5 text-sm text-gray-500 dark:text-gray-400" aria-label="Breadcrumb">
        <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 dark:hover:text-gray-300">{{ __('mypolka.admin.badge') }}</a>
        <x-svg.chevron-right class="size-4" />
        <span class="font-medium text-gray-800 dark:text-white/90">{{ __('mypolka.admin.nav.admins') }}</span>
    </nav>

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">{{ __('mypolka.admin.admins.title') }}</h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.admins.subtitle') }}</p>
        </div>
        <a href="{{ route('admin.admins.create') }}"
            class="inline-flex h-10 items-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white shadow-theme-xs transition hover:bg-brand-600">
            {{ __('mypolka.admin.admins.create') }}
        </a>
    </div>

    <x-ui.card class="rounded-2xl p-5 lg:p-6">
        <form method="GET" action="{{ route('admin.admins.index') }}" class="flex flex-wrap items-end gap-3">
            <x-ui.field class="min-w-64 flex-1 gap-1.5">
                <x-ui.field.label for="admins-search">{{ __('mypolka.admin.admins.search') }}</x-ui.field.label>
                <x-ui.input id="admins-search" name="search" type="search" value="{{ $filters['search'] ?? '' }}"
                    placeholder="{{ __('mypolka.admin.admins.searchPlaceholder') }}" />
            </x-ui.field>
            <x-ui.button type="submit">{{ __('mypolka.admin.admins.find') }}</x-ui.button>
            <a href="{{ route('admin.admins.index') }}"
                class="inline-flex h-10 items-center rounded-lg px-3 text-sm font-medium text-gray-600 hover:bg-gray-50 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white">
                {{ __('mypolka.admin.admins.reset') }}
            </a>
        </form>
    </x-ui.card>

    <x-ui.card class="mt-6 overflow-hidden rounded-2xl">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-100 text-start text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.admins.table.admin') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.admins.table.role') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.admins.table.status') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.admins.table.lastLogin') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.admins.table.created') }}</th>
                        <th class="px-5 py-3 text-end font-medium">{{ __('mypolka.admin.admins.table.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @forelse ($admins as $admin)
                        <tr>
                            <td class="px-5 py-3.5">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="font-medium text-gray-800 dark:text-white/90">{{ $admin->name }}</p>
                                    @if (auth('admin')->id() === $admin->id)
                                        <x-ui.badge variant="light" color="primary" size="sm">{{ __('mypolka.admin.admins.you') }}</x-ui.badge>
                                    @endif
                                </div>
                                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ $admin->email }}</p>
                            </td>
                            <td class="px-5 py-3.5 text-gray-600 dark:text-gray-300">
                                {{ $admin->role?->localizedName() ?? '—' }}
                            </td>
                            <td class="px-5 py-3.5">
                                <x-ui.badge variant="light" :color="$admin->is_active ? 'success' : 'gray'" size="sm">
                                    {{ $admin->is_active ? __('mypolka.admin.admins.statuses.active') : __('mypolka.admin.admins.statuses.inactive') }}
                                </x-ui.badge>
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap text-gray-500 dark:text-gray-400">
                                {{ $admin->last_login_at ? Format::dateTime($admin->last_login_at) : '—' }}
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap text-gray-500 dark:text-gray-400">
                                {{ Format::dateTime($admin->created_at) }}
                            </td>
                            <td class="px-5 py-3.5">
                                <div class="flex items-center justify-end gap-2">
                                    <a href="{{ route('admin.admins.edit', $admin) }}"
                                        class="inline-flex h-9 items-center rounded-lg border border-gray-300 px-3 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5">
                                        {{ __('mypolka.admin.admins.edit') }}
                                    </a>
                                    @if (auth('admin')->id() !== $admin->id)
                                        <form method="POST" action="{{ route('admin.admins.destroy', $admin) }}"
                                            onsubmit="return confirm('{{ addslashes(__('mypolka.admin.admins.deleteConfirm')) }}')">
                                            @csrf
                                            @method('DELETE')
                                            <x-ui.button type="submit" variant="ghost" size="xs" class="text-error-600 hover:text-error-700 dark:text-error-400">
                                                {{ __('mypolka.admin.admins.delete') }}
                                            </x-ui.button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                                {{ __('mypolka.admin.admins.empty') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($admins->hasPages())
            <div class="border-t border-gray-100 p-4 dark:border-gray-800">
                {{ $admins->links() }}
            </div>
        @endif
    </x-ui.card>
@endsection
