@extends('layouts.admin')

@use('App\Support\Format')

@section('page-title', __('mypolka.admin.nav.system'))

@section('content')
    @php
        $formatBytes = function (int|float|null $bytes): string {
            if ($bytes === null) {
                return '—';
            }

            $units = ['B', 'KB', 'MB', 'GB', 'TB'];
            $value = (float) $bytes;
            $unit = 0;

            while ($value >= 1024 && $unit < count($units) - 1) {
                $value /= 1024;
                $unit++;
            }

            return number_format($value, $unit === 0 ? 0 : 1, '.', ' ').' '.$units[$unit];
        };
        $schedulerHealthy = $health['scheduler']['healthy'];
    @endphp

    <nav class="mb-5 flex items-center gap-1.5 text-sm text-gray-500 dark:text-gray-400" aria-label="Breadcrumb">
        <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 dark:hover:text-gray-300">{{ __('mypolka.admin.badge') }}</a>
        <x-svg.chevron-right class="size-4" />
        <span class="font-medium text-gray-800 dark:text-white/90">{{ __('mypolka.admin.nav.system') }}</span>
    </nav>

    <div class="mb-6">
        <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">{{ __('mypolka.admin.system.title') }}</h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.system.subtitle') }}</p>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <x-ui.card class="gap-3 rounded-2xl p-5">
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.system.cards.database') }}</p>
            <p class="text-lg font-semibold text-gray-800 dark:text-white/90">
                {{ $health['database']['connected'] ? __('mypolka.admin.system.status.ok') : __('mypolka.admin.system.status.error') }}
            </p>
            <p class="text-xs text-gray-500 dark:text-gray-400">
                {{ $health['database']['driver'] }} · {{ $health['database']['name'] }}
            </p>
        </x-ui.card>

        <x-ui.card class="gap-3 rounded-2xl p-5">
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.system.cards.queue') }}</p>
            <p class="text-lg font-semibold text-gray-800 dark:text-white/90">
                {{ $health['queue']['pending'] ?? '—' }}
            </p>
            <p class="text-xs text-gray-500 dark:text-gray-400">
                {{ $health['queue']['driver'] }} · {{ __('mypolka.admin.system.cards.failed') }}: {{ $health['queue']['failed'] ?? '—' }}
            </p>
        </x-ui.card>

        <x-ui.card class="gap-3 rounded-2xl p-5">
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.system.cards.scheduler') }}</p>
            <p class="text-lg font-semibold text-gray-800 dark:text-white/90">
                {{ $schedulerHealthy ? __('mypolka.admin.system.status.running') : __('mypolka.admin.system.status.noData') }}
            </p>
            <p class="text-xs text-gray-500 dark:text-gray-400">
                {{ $health['scheduler']['last_run'] ? Format::dateTime($health['scheduler']['last_run']) : '—' }}
            </p>
        </x-ui.card>

        <x-ui.card class="gap-3 rounded-2xl p-5">
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.system.cards.cache') }}</p>
            <p class="text-lg font-semibold text-gray-800 dark:text-white/90">{{ $formatBytes($cacheUsage['total']['bytes']) }}</p>
            <p class="text-xs text-gray-500 dark:text-gray-400">
                {{ __('mypolka.admin.system.cards.cacheKeys', ['count' => number_format($cacheUsage['total']['keys'])]) }} · {{ $cacheUsage['driver'] }}
            </p>
            @if (auth('admin')->user()?->hasPermission('admin.cache.view'))
                <a href="{{ route('admin.cache.index') }}"
                    class="inline-flex text-xs font-medium text-brand-600 hover:text-brand-700 dark:text-brand-400 dark:hover:text-brand-300">
                    {{ __('mypolka.admin.system.cards.cacheOpen') }}
                </a>
            @endif
        </x-ui.card>

        <x-ui.card class="gap-3 rounded-2xl p-5">
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.system.cards.storage') }}</p>
            <p class="text-lg font-semibold text-gray-800 dark:text-white/90">{{ $formatBytes($health['storage']['free']) }}</p>
            <p class="text-xs text-gray-500 dark:text-gray-400">
                {{ __('mypolka.admin.system.fields.free') }}
                @if ($health['storage']['free_percent'] !== null)
                    · {{ $health['storage']['free_percent'] }}%
                @endif
            </p>
        </x-ui.card>
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-2">
        <x-ui.card class="gap-5 rounded-2xl p-5 lg:p-6">
            <div>
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">{{ __('mypolka.admin.system.application.title') }}</h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.system.application.hint') }}</p>
            </div>
            <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.system.application.name') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $health['app']['name'] }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.system.application.environment') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $health['app']['environment'] }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.system.application.laravel') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $health['app']['laravel'] }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.system.application.php') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $health['app']['php'] }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.system.application.timezone') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $health['app']['timezone'] }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.system.application.locale') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $health['app']['locale'] }}</dd>
                </div>
            </dl>
            @if ($health['app']['debug'])
                <p class="rounded-xl border border-warning-200 bg-warning-50 p-3 text-sm text-warning-700 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-300">
                    {{ __('mypolka.admin.system.application.debugEnabled') }}
                </p>
            @endif
        </x-ui.card>

        <x-ui.card class="gap-5 rounded-2xl p-5 lg:p-6">
            <div>
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">{{ __('mypolka.admin.system.infrastructure.title') }}</h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.system.infrastructure.hint') }}</p>
            </div>
            <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.system.fields.database') }}</dt>
                    <dd class="mt-1 flex items-center gap-2 font-medium text-gray-800 dark:text-white/90">
                        {{ $health['database']['driver'] }}
                        <x-ui.badge variant="light" :color="$health['database']['connected'] ? 'success' : 'error'" size="sm">
                            {{ $health['database']['connected'] ? __('mypolka.admin.system.status.ok') : __('mypolka.admin.system.status.error') }}
                        </x-ui.badge>
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.system.fields.queue') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $health['queue']['driver'] }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.system.fields.cache') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $health['cache']['driver'] }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.system.fields.session') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $health['cache']['session'] }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.system.fields.storageLink') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">
                        {{ $health['storage']['link_exists'] ? __('mypolka.admin.system.status.ok') : __('mypolka.admin.system.status.missing') }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.system.fields.storageWritable') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">
                        {{ $health['storage']['writable'] ? __('mypolka.admin.system.status.ok') : __('mypolka.admin.system.status.error') }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.system.fields.storageTotal') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $formatBytes($health['storage']['total']) }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.system.fields.lastSuccess') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">
                        {{ $health['sync']['last_success'] ? Format::dateTime($health['sync']['last_success']) : '—' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.system.fields.ozonStores') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $health['sync']['ozon_stores'] }}</dd>
                </div>
            </dl>
            @if ($health['database']['error'])
                <p class="rounded-xl border border-error-200 bg-error-50 p-3 text-sm text-error-700 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-300">
                    {{ $health['database']['error'] }}
                </p>
            @endif
        </x-ui.card>
    </div>

    <x-ui.card class="mt-6 overflow-hidden rounded-2xl">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-5 py-4 dark:border-gray-800">
            <div>
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">{{ __('mypolka.admin.system.failedJobs.title') }}</h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    {{ __('mypolka.admin.system.failedJobs.count', ['count' => $health['queue']['failed'] ?? 0]) }}
                </p>
            </div>
        </div>

        @if ($health['queue']['recent_failed']->isEmpty())
            <p class="px-5 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                {{ __('mypolka.admin.system.failedJobs.empty') }}
            </p>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-100 text-start text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                            <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.system.failedJobs.failedAt') }}</th>
                            <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.system.failedJobs.queue') }}</th>
                            <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.system.failedJobs.exception') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($health['queue']['recent_failed'] as $job)
                            <tr>
                                <td class="px-5 py-3.5 whitespace-nowrap text-gray-500 dark:text-gray-400">
                                    {{ Format::dateTime($job['failed_at']) }}
                                </td>
                                <td class="px-5 py-3.5 text-gray-600 dark:text-gray-300">
                                    {{ $job['queue'] ?: '—' }}
                                    <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ $job['connection'] }}</p>
                                </td>
                                <td class="max-w-xl px-5 py-3.5 text-gray-600 dark:text-gray-300">{{ $job['exception'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.card>
@endsection
