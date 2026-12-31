@extends('layouts.admin')

@use('App\Support\Format')

@section('page-title', __('mypolka.admin.nav.audit'))

@section('content')
    <nav class="mb-5 flex flex-wrap items-center gap-1.5 text-sm text-gray-500 dark:text-gray-400" aria-label="Breadcrumb">
        <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 dark:hover:text-gray-300">{{ __('mypolka.admin.badge') }}</a>
        <x-svg.chevron-right class="size-4" />
        <a href="{{ route('admin.audit.index') }}" class="hover:text-gray-700 dark:hover:text-gray-300">{{ __('mypolka.admin.nav.audit') }}</a>
        <x-svg.chevron-right class="size-4" />
        <span class="font-medium text-gray-800 dark:text-white/90">#{{ $log->id }}</span>
    </nav>

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">
                {{ __('mypolka.admin.audit.showTitle', ['id' => $log->id]) }}
            </h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $log->actionLabel() }}</p>
        </div>
        <a href="{{ route('admin.audit.index') }}"
            class="inline-flex h-10 items-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5">
            {{ __('mypolka.admin.audit.backToList') }}
        </a>
    </div>

    <x-ui.card class="gap-5 rounded-2xl p-5 lg:p-6">
        <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
            <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.audit.fields.admin') }}</dt>
                <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $log->admin?->name ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.audit.fields.action') }}</dt>
                <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $log->actionLabel() }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.audit.fields.subject') }}</dt>
                <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $log->subjectLabel() }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.audit.fields.when') }}</dt>
                <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ Format::dateTime($log->created_at) }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.audit.fields.ip') }}</dt>
                <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $log->ip ?: '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.audit.fields.userAgent') }}</dt>
                <dd class="mt-1 break-all font-medium text-gray-800 dark:text-white/90">{{ $log->user_agent ?: '—' }}</dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.audit.fields.reason') }}</dt>
                <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $log->reason ?: '—' }}</dd>
            </div>
        </dl>
    </x-ui.card>

    <x-ui.card class="mt-6 gap-4 rounded-2xl p-5 lg:p-6">
        <div>
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">{{ __('mypolka.admin.audit.changes.title') }}</h2>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.audit.changes.hint') }}</p>
        </div>

        @if ($log->changes)
            <pre class="overflow-x-auto rounded-xl bg-gray-950 p-4 text-xs leading-5 text-gray-100">{{ json_encode($log->changes, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
        @else
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.audit.changes.empty') }}</p>
        @endif
    </x-ui.card>
@endsection
