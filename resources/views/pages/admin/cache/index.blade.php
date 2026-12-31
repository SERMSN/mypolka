@extends('layouts.admin')

@use('App\Support\Format')

@section('page-title', __('mypolka.admin.nav.cache'))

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
        $storesWithCache = collect($usage['stores'])->where('keys', '>', 0)->count();
        $storesTotal = count($usage['stores']);
    @endphp

    <nav class="mb-5 flex items-center gap-1.5 text-sm text-gray-500 dark:text-gray-400" aria-label="Breadcrumb">
        <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 dark:hover:text-gray-300">{{ __('mypolka.admin.badge') }}</a>
        <x-svg.chevron-right class="size-4" />
        <span class="font-medium text-gray-800 dark:text-white/90">{{ __('mypolka.admin.nav.cache') }}</span>
    </nav>

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">{{ __('mypolka.admin.cache.title') }}</h1>
            <p class="mt-1 max-w-3xl text-sm text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.cache.subtitle') }}</p>
        </div>
        <a href="{{ route('admin.settings.show', 'cabinet') }}"
            class="inline-flex h-10 items-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5">
            {{ __('mypolka.admin.cache.settings.open') }}
        </a>
    </div>

    @if (! $usage['available'])
        <x-ui.alert variant="warning" class="mb-6 p-4">
            <x-svg.info-circle class="size-5" />
            <x-ui.alert.description>
                {{ __('mypolka.admin.cache.unavailable.text', ['driver' => $usage['driver']]) }}
                @if ($usage['error'])
                    <span class="block pt-1 font-mono text-xs opacity-80">{{ $usage['error'] }}</span>
                @endif
            </x-ui.alert.description>
        </x-ui.alert>
    @endif

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.card class="gap-3 rounded-2xl p-5">
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.cache.cards.total') }}</p>
            <p class="text-lg font-semibold text-gray-800 dark:text-white/90">{{ $formatBytes($usage['total']['bytes']) }}</p>
            <p class="text-xs text-gray-500 dark:text-gray-400">
                {{ __('mypolka.admin.cache.cards.totalHint', ['keys' => number_format($usage['total']['keys'])]) }}
            </p>
        </x-ui.card>

        <x-ui.card class="gap-3 rounded-2xl p-5">
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.cache.cards.keys') }}</p>
            <p class="text-lg font-semibold text-gray-800 dark:text-white/90">{{ number_format($usage['total']['keys']) }}</p>
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.cache.cards.keysHint') }}</p>
        </x-ui.card>

        <x-ui.card class="gap-3 rounded-2xl p-5">
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.cache.cards.stores') }}</p>
            <p class="text-lg font-semibold text-gray-800 dark:text-white/90">{{ $storesWithCache }} / {{ $storesTotal }}</p>
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.cache.cards.storesHint') }}</p>
        </x-ui.card>

        <x-ui.card class="gap-3 rounded-2xl p-5">
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.cache.cards.storage') }}</p>
            <p class="text-lg font-semibold text-gray-800 dark:text-white/90">
                {{ $usage['driver'] }}@if ($usage['database'] !== null) · DB {{ $usage['database'] }}@endif
            </p>
            <p class="text-xs text-gray-500 dark:text-gray-400">
                {{ $usage['connection'] }}@if ($usage['prefix']) · {{ $usage['prefix'] }}@endif
            </p>
        </x-ui.card>
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <x-ui.card class="gap-5 rounded-2xl p-5 lg:p-6 xl:col-span-2">
            <div>
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">{{ __('mypolka.admin.cache.settings.title') }}</h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.cache.settings.hint') }}</p>
            </div>

            @if ($cacheSettings->isEmpty())
                <p class="rounded-xl border border-gray-200 p-4 text-sm text-gray-500 dark:border-gray-800 dark:text-gray-400">
                    {{ __('mypolka.admin.cache.settings.missing') }}
                </p>
            @else
                <form method="POST" action="{{ route('admin.cache.update') }}" class="space-y-5">
                    @csrf
                    @method('PATCH')

                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                        @foreach ($cacheSettings as $setting)
                            @php
                                $inputType = $catalog->inputType($setting);
                                $value = old('settings.'.$setting->id, $setting->value);
                            @endphp
                            <div class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <label for="cache-setting-{{ $setting->id }}"
                                            class="block text-sm font-medium text-gray-800 dark:text-white/90">
                                            {{ $catalog->settingLabel($setting) }}
                                        </label>
                                        @if ($catalog->settingDescription($setting))
                                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                                {{ $catalog->settingDescription($setting) }}
                                            </p>
                                        @endif
                                    </div>
                                </div>

                                <div class="mt-3">
                                    @if ($inputType === 'checkbox')
                                        <input type="hidden" name="settings[{{ $setting->id }}]" value="0">
                                        <label for="cache-setting-{{ $setting->id }}"
                                            class="flex cursor-pointer items-center gap-2.5 text-sm text-gray-600 dark:text-gray-300">
                                            <input id="cache-setting-{{ $setting->id }}" name="settings[{{ $setting->id }}]"
                                                type="checkbox" value="1" @checked((bool) $value)
                                                class="size-4 rounded border-gray-300 accent-brand-500 dark:border-gray-700 dark:bg-gray-900">
                                            {{ __('mypolka.admin.settings.toggle') }}
                                        </label>
                                    @else
                                        <x-ui.input id="cache-setting-{{ $setting->id }}" name="settings[{{ $setting->id }}]"
                                            type="number" step="1" value="{{ $value }}"
                                            aria-invalid="{{ $errors->has('settings.'.$setting->id) ? 'true' : 'false' }}" />
                                    @endif
                                </div>

                                <p class="mt-2 break-all font-mono text-[11px] text-gray-400 dark:text-gray-500">{{ $setting->key }}</p>

                                @error('settings.'.$setting->id)
                                    <x-ui.field.error class="mt-2">{{ $message }}</x-ui.field.error>
                                @enderror
                            </div>
                        @endforeach
                    </div>

                    <x-ui.button type="submit">{{ __('mypolka.admin.cache.settings.save') }}</x-ui.button>
                </form>
            @endif
        </x-ui.card>

        <x-ui.card class="gap-5 rounded-2xl p-5 lg:p-6">
            <div>
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">{{ __('mypolka.admin.cache.actions.title') }}</h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.cache.actions.hint') }}</p>
            </div>

            <form method="POST" action="{{ route('admin.cache.clear') }}"
                data-confirm="{{ __('mypolka.admin.cache.actions.clearAllConfirm') }}" x-data
                x-on:submit="if (! confirm($el.dataset.confirm)) $event.preventDefault()">
                @csrf
                <x-ui.button type="submit" variant="destructive" class="w-full">
                    <x-svg.refresh class="size-4" />
                    {{ __('mypolka.admin.cache.actions.clearAll') }}
                </x-ui.button>
            </form>

            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.cache.actions.clearAllNote') }}</p>

            <dl class="grid grid-cols-2 gap-3 border-t border-gray-100 pt-4 text-sm dark:border-gray-800">
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.cache.system.title') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ number_format($usage['system']['keys']) }}</dd>
                    <dd class="text-xs text-gray-500 dark:text-gray-400">{{ $formatBytes($usage['system']['bytes']) }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.cache.cards.storage') }}</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $usage['driver'] }}</dd>
                    <dd class="text-xs text-gray-500 dark:text-gray-400">{{ $usage['connection'] }}</dd>
                </div>
            </dl>
        </x-ui.card>
    </div>

    <x-ui.card class="mt-6 overflow-hidden rounded-2xl">
        <div class="border-b border-gray-100 px-5 py-4 dark:border-gray-800">
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">{{ __('mypolka.admin.cache.stores.title') }}</h2>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.cache.stores.hint') }}</p>
        </div>

        @if ($usage['stores'] === [])
            <p class="px-5 py-10 text-center text-sm text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.cache.stores.empty') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-100 text-start text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                            <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.cache.stores.store') }}</th>
                            <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.cache.stores.owner') }}</th>
                            <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.cache.stores.marketplace') }}</th>
                            <th class="px-5 py-3 text-end font-medium">{{ __('mypolka.admin.cache.stores.keys') }}</th>
                            <th class="px-5 py-3 text-end font-medium">{{ __('mypolka.admin.cache.stores.memory') }}</th>
                            <th class="px-5 py-3 text-end font-medium">{{ __('mypolka.admin.cache.stores.share') }}</th>
                            <th class="px-5 py-3 text-end font-medium">{{ __('mypolka.admin.cache.stores.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($usage['stores'] as $store)
                            <tr>
                                <td class="px-5 py-3.5">
                                    <a href="{{ route('admin.stores.show', $store['id']) }}"
                                        class="font-medium text-gray-800 hover:text-brand-500 dark:text-white/90 dark:hover:text-brand-400">
                                        {{ $store['name'] }}
                                    </a>
                                    @if ($store['shared_keys'] > 0)
                                        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                            {{ __('mypolka.admin.cache.stores.shared', ['count' => $store['shared_keys']]) }}
                                        </p>
                                    @endif
                                </td>
                                <td class="px-5 py-3.5">
                                    @if ($store['owner'])
                                        <p class="font-medium text-gray-800 dark:text-white/90">{{ $store['owner'] }}</p>
                                        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ $store['email'] }}</p>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="px-5 py-3.5 text-gray-600 dark:text-gray-300">{{ $store['marketplace'] }}</td>
                                <td class="px-5 py-3.5 text-end text-gray-600 dark:text-gray-300">{{ number_format($store['keys']) }}</td>
                                <td class="px-5 py-3.5 text-end font-medium text-gray-800 dark:text-white/90">{{ $formatBytes($store['bytes']) }}</td>
                                <td class="px-5 py-3.5 text-end text-gray-600 dark:text-gray-300">{{ Format::percent($store['percent']) }}</td>
                                <td class="px-5 py-3.5 text-end">
                                    <form method="POST" action="{{ route('admin.cache.stores.clear', $store['id']) }}"
                                        data-confirm="{{ __('mypolka.admin.cache.actions.clearStoreConfirm', ['store' => $store['name']]) }}" x-data
                                        x-on:submit="if (! confirm($el.dataset.confirm)) $event.preventDefault()">
                                        @csrf
                                        <x-ui.button type="submit" variant="outline" size="xs">
                                            {{ __('mypolka.admin.cache.actions.clearStore') }}
                                        </x-ui.button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="border-t border-gray-100 px-5 py-3 text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                {{ __('mypolka.admin.cache.stores.sharedHint') }}
            </p>
        @endif
    </x-ui.card>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-2">
        <x-ui.card class="overflow-hidden rounded-2xl">
            <div class="border-b border-gray-100 px-5 py-4 dark:border-gray-800">
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">{{ __('mypolka.admin.cache.types.title') }}</h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.cache.types.hint') }}</p>
            </div>

            @if ($usage['types'] === [])
                <p class="px-5 py-10 text-center text-sm text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.cache.types.empty') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-100 text-start text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                                <th class="px-5 py-3 font-medium">{{ __('mypolka.admin.cache.types.type') }}</th>
                                <th class="px-5 py-3 text-end font-medium">{{ __('mypolka.admin.cache.types.keys') }}</th>
                                <th class="px-5 py-3 text-end font-medium">{{ __('mypolka.admin.cache.types.memory') }}</th>
                                <th class="px-5 py-3 text-end font-medium">{{ __('mypolka.admin.cache.types.share') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($usage['types'] as $type)
                                <tr>
                                    <td class="px-5 py-3.5 font-medium text-gray-800 dark:text-white/90">{{ $type['label'] }}</td>
                                    <td class="px-5 py-3.5 text-end text-gray-600 dark:text-gray-300">{{ number_format($type['keys']) }}</td>
                                    <td class="px-5 py-3.5 text-end text-gray-600 dark:text-gray-300">{{ $formatBytes($type['bytes']) }}</td>
                                    <td class="px-5 py-3.5 text-end text-gray-600 dark:text-gray-300">{{ Format::percent($type['percent']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.card>

        <x-ui.card class="gap-5 rounded-2xl p-5 lg:p-6">
            <div>
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">{{ __('mypolka.admin.cache.system.title') }}</h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.cache.system.hint') }}</p>
            </div>
            <dl class="grid grid-cols-2 gap-4">
                <div class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.cache.system.keys') }}</dt>
                    <dd class="mt-1 text-lg font-semibold text-gray-800 dark:text-white/90">{{ number_format($usage['system']['keys']) }}</dd>
                </div>
                <div class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.cache.system.memory') }}</dt>
                    <dd class="mt-1 text-lg font-semibold text-gray-800 dark:text-white/90">{{ $formatBytes($usage['system']['bytes']) }}</dd>
                </div>
            </dl>
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.cache.system.note') }}</p>
        </x-ui.card>
    </div>
@endsection
