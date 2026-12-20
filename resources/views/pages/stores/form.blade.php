@extends('layouts.app')

@section('content')
    @php
        $marketplaceConnections = collect(config('marketplaces', []))
            ->mapWithKeys(fn (array $marketplace, string $key): array => [
                $key => [
                    'api_key' => (bool) data_get($marketplace, 'connection.api_key', true),
                    'client_id' => (bool) data_get($marketplace, 'connection.client_id', false),
                ],
            ])
            ->all();
    @endphp

    <x-common.page-breadcrumb page-title="mypolka.stores.title" />

    <div class="mb-6">
        <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">
            {{ $isEdit ? __('mypolka.stores.editTitle') : __('mypolka.stores.createTitle') }}
        </h1>
        <p class="mt-1 max-w-2xl text-sm text-gray-500 dark:text-gray-400">
            {{ __('mypolka.stores.subtitle') }}
        </p>
    </div>

    <div class="max-w-3xl">
        <x-ui.card class="gap-6 rounded-2xl p-5 lg:p-6">
            @if ($errors->any())
                <x-ui.alert variant="destructive" class="p-4">
                    <x-svg.octagon-alert class="size-5" />
                    <x-ui.alert.description>{{ __('mypolka.stores.errorTitle') }}</x-ui.alert.description>
                </x-ui.alert>
            @endif

            <form method="POST" action="{{ $isEdit ? route('stores.update', $store) : route('stores.store') }}"
                class="space-y-6"
                x-data="{
                    marketplace: @js(old('marketplace', $store?->marketplace)),
                    connections: @js($marketplaceConnections),
                    requires(field) {
                        if (! this.marketplace) {
                            return field === 'api_key';
                        }

                        return Boolean(this.connections[this.marketplace]?.[field]);
                    }
                }">
                @csrf
                @if ($isEdit)
                    @method('PATCH')
                @endif

                <div class="grid grid-cols-1 gap-5">
                    <x-ui.field data-invalid="{{ $errors->has('store_name') ? 'true' : 'false' }}" class="gap-1.5">
                        <x-ui.field.label for="store_name">
                            {{ __('mypolka.fields.store_name') }} <span class="text-error-500">*</span>
                        </x-ui.field.label>
                        <x-ui.input id="store_name" name="store_name" type="text"
                            value="{{ old('store_name', $store?->store_name) }}" required autocomplete="organization"
                            placeholder="{{ __('mypolka.stores.storeNamePlaceholder') }}"
                            aria-invalid="{{ $errors->has('store_name') ? 'true' : 'false' }}" />
                        @error('store_name')
                            <x-ui.field.error>{{ $message }}</x-ui.field.error>
                        @enderror
                    </x-ui.field>

                    <x-ui.field data-invalid="{{ $errors->has('marketplace') ? 'true' : 'false' }}" class="gap-1.5">
                        <x-ui.field.label for="marketplace">
                            {{ __('mypolka.fields.marketplace') }} <span class="text-error-500">*</span>
                        </x-ui.field.label>
                        <span class="relative block">
                            <select id="marketplace" name="marketplace" required x-model="marketplace"
                                class="h-11 w-full appearance-none rounded-lg border border-gray-300 bg-white py-2 ps-3.5 pe-9 text-sm text-gray-700 shadow-theme-xs transition-colors focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:focus:border-brand-500/40">
                                <option value="" disabled @selected(! old('marketplace', $store?->marketplace))>
                                    {{ __('mypolka.stores.marketplacePlaceholder') }}
                                </option>
                                @foreach (config('marketplaces', []) as $key => $marketplace)
                                    <option value="{{ $key }}" @selected(old('marketplace', $store?->marketplace) === $key)>
                                        {{ __($marketplace['label']) }}
                                    </option>
                                @endforeach
                            </select>
                            <x-svg.chevron-down class="pointer-events-none absolute end-3 top-1/2 size-4 -translate-y-1/2 text-gray-500 dark:text-gray-400" />
                        </span>
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.stores.marketplaceHint') }}</p>
                        @error('marketplace')
                            <x-ui.field.error>{{ $message }}</x-ui.field.error>
                        @enderror
                    </x-ui.field>
                </div>

                <div class="space-y-5 border-t border-gray-100 pt-6 dark:border-gray-800">
                    <div>
                        <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                            {{ __('mypolka.stores.connectionTitle') }}
                        </h2>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            {{ __('mypolka.stores.connectionSubtitle') }}
                        </p>
                    </div>

                    <div class="grid grid-cols-1 gap-5">
                        <x-ui.field data-invalid="{{ $errors->has('api_key') ? 'true' : 'false' }}" class="gap-1.5"
                            x-show="requires('api_key')">
                            <x-ui.field.label for="api_key">{{ __('mypolka.fields.api_key') }}</x-ui.field.label>
                            <x-ui.input id="api_key" name="api_key" type="text"
                                value="{{ old('api_key', $store?->api_key) }}" autocomplete="off" spellcheck="false"
                                placeholder="{{ __('mypolka.stores.apiKeyPlaceholder') }}"
                                x-bind:disabled="! requires('api_key')"
                                aria-invalid="{{ $errors->has('api_key') ? 'true' : 'false' }}" />
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.stores.apiKeyHint') }}</p>
                            @error('api_key')
                                <x-ui.field.error>{{ $message }}</x-ui.field.error>
                            @enderror
                        </x-ui.field>

                        <x-ui.field data-invalid="{{ $errors->has('client_id') ? 'true' : 'false' }}" class="gap-1.5"
                            x-show="requires('client_id')" x-cloak>
                            <x-ui.field.label for="client_id">{{ __('mypolka.fields.client_id') }}</x-ui.field.label>
                            <x-ui.input id="client_id" name="client_id" type="text"
                                value="{{ old('client_id', $store?->client_id) }}" autocomplete="off" spellcheck="false"
                                placeholder="{{ __('mypolka.stores.clientIdPlaceholder') }}"
                                x-bind:disabled="! requires('client_id')"
                                aria-invalid="{{ $errors->has('client_id') ? 'true' : 'false' }}" />
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.stores.clientIdHint') }}</p>
                            @error('client_id')
                                <x-ui.field.error>{{ $message }}</x-ui.field.error>
                            @enderror
                        </x-ui.field>
                    </div>
                </div>

                @if (! $isEdit)
                    <p class="rounded-xl bg-gray-50 px-4 py-3 text-xs text-gray-500 dark:bg-white/5 dark:text-gray-400">
                        {{ __('mypolka.stores.demoSeedHint') }}
                    </p>
                @endif

                <div class="flex flex-col-reverse gap-3 border-t border-gray-100 pt-6 sm:flex-row sm:items-center sm:justify-end dark:border-gray-800">
                    <x-ui.button as="a" :href="route('stores.index')" variant="outline">
                        {{ __('mypolka.stores.back') }}
                    </x-ui.button>
                    <x-ui.button type="submit">
                        {{ __('mypolka.stores.save') }}
                    </x-ui.button>
                </div>
            </form>
        </x-ui.card>
    </div>
@endsection
