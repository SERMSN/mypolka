@extends('layouts.admin')

@section('page-title', __('mypolka.admin.nav.settings'))

@section('content')
    <nav class="mb-5 flex flex-wrap items-center gap-1.5 text-sm text-gray-500 dark:text-gray-400" aria-label="Breadcrumb">
        <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 dark:hover:text-gray-300">{{ __('mypolka.admin.badge') }}</a>
        <x-svg.chevron-right class="size-4" />
        <a href="{{ route('admin.settings.index') }}" class="hover:text-gray-700 dark:hover:text-gray-300">{{ __('mypolka.admin.nav.settings') }}</a>
        <x-svg.chevron-right class="size-4" />
        <span class="font-medium text-gray-800 dark:text-white/90">{{ $groupLabel }}</span>
    </nav>

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">{{ $groupLabel }}</h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $groupDescription }}</p>
        </div>
        <a href="{{ route('admin.settings.index') }}"
            class="inline-flex h-10 items-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5">
            {{ __('mypolka.admin.settings.allSettings') }}
        </a>
    </div>

    <div class="mb-6 flex flex-wrap gap-2">
        @foreach ($groups as $tab)
            <a href="{{ route('admin.settings.show', $tab['code']) }}"
                class="inline-flex h-9 items-center rounded-lg border px-3 text-sm font-medium transition {{ $tab['code'] === $group ? 'border-brand-300 bg-brand-50 text-brand-600 dark:border-brand-500/50 dark:bg-brand-500/15 dark:text-brand-400' : 'border-gray-300 text-gray-600 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-400 dark:hover:bg-white/5' }}">
                {{ $tab['label'] }}
            </a>
        @endforeach
    </div>

    <form method="POST" action="{{ route('admin.settings.update', $group) }}" class="space-y-6">
        @csrf
        @method('PATCH')

        @foreach ($sections as $section)
            <x-ui.card class="gap-5 rounded-2xl p-5 lg:p-6">
                <div>
                    <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">{{ $section['label'] }}</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        {{ __('mypolka.admin.settings.sectionHint', ['count' => $section['settings']->count()]) }}
                    </p>
                </div>

                <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                    @foreach ($section['settings'] as $setting)
                        @php
                            $inputType = $catalog->inputType($setting);
                            $label = $catalog->settingLabel($setting);
                            $description = $catalog->settingDescription($setting);
                            $defaultValue = $inputType === 'json'
                                ? json_encode($setting->value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                                : $setting->value;
                            $value = old('settings.'.$setting->id, $defaultValue);
                        @endphp
                        <div id="setting-{{ $setting->id }}"
                            class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <label for="setting-{{ $setting->id }}"
                                        class="block text-sm font-medium text-gray-800 dark:text-white/90">
                                        {{ $label }}
                                    </label>
                                    @if ($description)
                                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $description }}</p>
                                    @endif
                                </div>
                                <button type="submit" form="reset-setting-{{ $setting->id }}"
                                    class="shrink-0 text-xs font-medium text-gray-500 transition hover:text-brand-500 dark:text-gray-400 dark:hover:text-brand-400">
                                    {{ __('mypolka.admin.settings.reset') }}
                                </button>
                            </div>

                            <div class="mt-3">
                                @if ($inputType === 'checkbox')
                                    <input type="hidden" name="settings[{{ $setting->id }}]" value="0">
                                    <label for="setting-{{ $setting->id }}" class="flex cursor-pointer items-center gap-2.5 text-sm text-gray-600 dark:text-gray-300">
                                        <input id="setting-{{ $setting->id }}" name="settings[{{ $setting->id }}]" type="checkbox" value="1"
                                            @checked((bool) $value)
                                            class="size-4 rounded border-gray-300 accent-brand-500 dark:border-gray-700 dark:bg-gray-900">
                                        {{ __('mypolka.admin.settings.toggle') }}
                                    </label>
                                @elseif ($inputType === 'json')
                                    <x-ui.textarea id="setting-{{ $setting->id }}" name="settings[{{ $setting->id }}]" rows="3"
                                        aria-invalid="{{ $errors->has('settings.'.$setting->id) ? 'true' : 'false' }}">{{ $value }}</x-ui.textarea>
                                @elseif ($inputType === 'select')
                                    <select id="setting-{{ $setting->id }}" name="settings[{{ $setting->id }}]"
                                        aria-invalid="{{ $errors->has('settings.'.$setting->id) ? 'true' : 'false' }}"
                                        class="h-11 w-full rounded-[10px] border border-gray-300 bg-white px-3 text-sm text-gray-800 shadow-theme-xs outline-hidden focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                                        @foreach ($catalog->options($setting) as $optionValue => $optionLabel)
                                            <option value="{{ $optionValue }}" @selected((string) $value === (string) $optionValue)>
                                                {{ $optionLabel }}
                                            </option>
                                        @endforeach
                                    </select>
                                @elseif ($inputType === 'number')
                                    <x-ui.input id="setting-{{ $setting->id }}" name="settings[{{ $setting->id }}]"
                                        type="number" step="{{ $setting->type === 'float' ? '0.0001' : '1' }}"
                                        value="{{ $value }}"
                                        placeholder="{{ $setting->type === 'null' ? __('mypolka.admin.settings.unlimited') : '' }}"
                                        aria-invalid="{{ $errors->has('settings.'.$setting->id) ? 'true' : 'false' }}" />
                                @else
                                    <x-ui.input id="setting-{{ $setting->id }}" name="settings[{{ $setting->id }}]"
                                        type="text" value="{{ $value }}"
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
            </x-ui.card>
        @endforeach

        <div class="flex flex-wrap items-center gap-3">
            <x-ui.button type="submit">{{ __('mypolka.admin.settings.save') }}</x-ui.button>
            <a href="{{ route('admin.settings.index') }}"
                class="inline-flex h-10 items-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5">
                {{ __('mypolka.admin.settings.cancel') }}
            </a>
        </div>
    </form>

    @foreach ($sections as $section)
        @foreach ($section['settings'] as $setting)
            <form id="reset-setting-{{ $setting->id }}" method="POST"
                action="{{ route('admin.settings.reset', $setting) }}" class="hidden">
                @csrf
            </form>
        @endforeach
    @endforeach
@endsection
