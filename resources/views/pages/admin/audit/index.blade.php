@extends('layouts.admin')

@use('App\Support\Format')

@section('page-title', __('mypolka.admin.nav.audit'))

@section('content')
    <nav class="mb-5 flex items-center gap-1.5 text-sm text-gray-500 dark:text-gray-400" aria-label="Breadcrumb">
        <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 dark:hover:text-gray-300">{{ __('mypolka.admin.badge') }}</a>
        <x-svg.chevron-right class="size-4" />
        <span class="font-medium text-gray-800 dark:text-white/90">{{ __('mypolka.admin.nav.audit') }}</span>
    </nav>

    <div class="mb-6">
        <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">{{ __('mypolka.admin.audit.title') }}</h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.audit.subtitle') }}</p>
    </div>

    <x-ui.card class="rounded-2xl p-5 lg:p-6">
        <form method="GET" action="{{ route('admin.audit.index') }}"
            class="grid grid-cols-1 items-end gap-3 sm:grid-cols-2 xl:grid-cols-[repeat(4,minmax(0,1fr))_auto]">
            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="audit-admin">{{ __('mypolka.admin.audit.filters.admin') }}</x-ui.field.label>
                <select id="audit-admin" name="admin_id"
                    class="h-11 w-full rounded-[10px] border border-gray-300 bg-white px-3 text-sm text-gray-800 shadow-theme-xs outline-hidden focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    <option value="">{{ __('mypolka.admin.audit.filters.allAdmins') }}</option>
                    @foreach ($admins as $admin)
                        <option value="{{ $admin->id }}" @selected((string) ($filters['admin_id'] ?? '') === (string) $admin->id)>
                            {{ $admin->name }}
                        </option>
                    @endforeach
                </select>
            </x-ui.field>

            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="audit-action">{{ __('mypolka.admin.audit.filters.action') }}</x-ui.field.label>
                <select id="audit-action" name="action"
                    class="h-11 w-full rounded-[10px] border border-gray-300 bg-white px-3 text-sm text-gray-800 shadow-theme-xs outline-hidden focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    <option value="">{{ __('mypolka.admin.audit.filters.allActions') }}</option>
                    @foreach ($actions as $action)
                        <option value="{{ $action }}" @selected(($filters['action'] ?? '') === $action)>
                            {{ $catalog[$action] ?? $action }}
                        </option>
                    @endforeach
                </select>
            </x-ui.field>

            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="audit-date-from">{{ __('mypolka.admin.audit.filters.dateFrom') }}</x-ui.field.label>
                <x-ui.input id="audit-date-from" name="date_from" type="date" value="{{ $filters['date_from'] ?? '' }}" />
            </x-ui.field>

            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="audit-date-to">{{ __('mypolka.admin.audit.filters.dateTo') }}</x-ui.field.label>
                <x-ui.input id="audit-date-to" name="date_to" type="date" value="{{ $filters['date_to'] ?? '' }}" />
            </x-ui.field>

            <div class="flex items-center gap-2">
                <x-ui.button type="submit">{{ __('mypolka.admin.audit.filters.apply') }}</x-ui.button>
                <a href="{{ route('admin.audit.index') }}"
                    class="inline-flex h-10 items-center rounded-lg px-3 text-sm font-medium text-gray-600 hover:bg-gray-50 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white">
                    {{ __('mypolka.admin.audit.filters.reset') }}
                </a>
            </div>
        </form>
    </x-ui.card>

    <x-ui.card class="mt-6 overflow-hidden rounded-2xl">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-100 text-start text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.audit.table.when') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.audit.table.admin') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.audit.table.action') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.audit.table.subject') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.audit.table.reason') }}</th>
                        <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.audit.table.ip') }}</th>
                        <th class="px-5 py-3 text-end font-medium">{{ __('mypolka.admin.audit.table.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @forelse ($logs as $log)
                        <tr>
                            <td class="px-5 py-3.5 whitespace-nowrap text-gray-500 dark:text-gray-400">
                                {{ Format::dateTime($log->created_at) }}
                            </td>
                            <td class="px-5 py-3.5 text-gray-600 dark:text-gray-300">
                                {{ $log->admin?->name ?? '—' }}
                            </td>
                            <td class="px-5 py-3.5 font-medium text-gray-800 dark:text-white/90">{{ $log->actionLabel() }}</td>
                            <td class="px-5 py-3.5 text-gray-600 dark:text-gray-300">{{ $log->subjectLabel() }}</td>
                            <td class="max-w-64 px-5 py-3.5 truncate text-gray-500 dark:text-gray-400" title="{{ $log->reason }}">
                                {{ $log->reason ?: '—' }}
                            </td>
                            <td class="px-5 py-3.5 font-mono text-xs text-gray-500 dark:text-gray-400">{{ $log->ip ?: '—' }}</td>
                            <td class="px-5 py-3.5 text-end">
                                <a href="{{ route('admin.audit.show', $log) }}"
                                    class="inline-flex h-9 items-center rounded-lg border border-gray-300 px-3 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5">
                                    {{ __('mypolka.admin.audit.open') }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                                {{ __('mypolka.admin.audit.empty') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($logs->hasPages())
            <div class="border-t border-gray-100 p-4 dark:border-gray-800">
                {{ $logs->links() }}
            </div>
        @endif
    </x-ui.card>
@endsection
