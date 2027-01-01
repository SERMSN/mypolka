@extends('layouts.app')

@use('App\Support\Sync\SyncErrorCategory')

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

        $identityLocked = $isEdit && filled($store?->marketplace);
        $marketplaceValue = $identityLocked ? $store?->marketplace : old('marketplace', $store?->marketplace);
        $storeNameValue = $identityLocked
            ? ($store?->ozon_company_name ?: $store?->store_name)
            : old('store_name', $store?->store_name);
        $identityHint = $store?->marketplace === 'ozon'
            ? __('mypolka.stores.identityLockedApi', ['marketplace' => $store->marketplaceLabel()])
            : __('mypolka.stores.identityLocked');
        $allowedMarketplaces ??= array_keys(config('marketplaces', []));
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
                    marketplace: @js($marketplaceValue),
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
                            {{ __('mypolka.fields.store_name') }}
                            @unless ($identityLocked)
                                <span class="text-error-500">*</span>
                            @endunless
                        </x-ui.field.label>
                        <x-ui.input id="store_name" name="store_name" type="text"
                            value="{{ $storeNameValue }}" :required="! $identityLocked"
                            :disabled="$identityLocked" autocomplete="organization"
                            placeholder="{{ __('mypolka.stores.storeNamePlaceholder') }}"
                            aria-invalid="{{ $errors->has('store_name') ? 'true' : 'false' }}" />
                        @if ($identityLocked)
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $identityHint }}</p>
                        @endif
                        @error('store_name')
                            <x-ui.field.error>{{ $message }}</x-ui.field.error>
                        @enderror
                    </x-ui.field>

                    <x-ui.field data-invalid="{{ $errors->has('marketplace') ? 'true' : 'false' }}" class="gap-1.5">
                        <x-ui.field.label for="marketplace">
                            {{ __('mypolka.fields.marketplace') }}
                            @unless ($identityLocked)
                                <span class="text-error-500">*</span>
                            @endunless
                        </x-ui.field.label>
                        <span class="relative block">
                            <select id="marketplace" name="marketplace" @required(! $identityLocked)
                                @disabled($identityLocked) x-model="marketplace"
                                class="h-11 w-full appearance-none rounded-lg border border-gray-300 bg-white py-2 ps-3.5 pe-9 text-sm text-gray-700 shadow-theme-xs transition-colors focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:focus:border-brand-500/40">
                                <option value="" disabled @selected(! $marketplaceValue)>
                                    {{ __('mypolka.stores.marketplacePlaceholder') }}
                                </option>
                                @foreach (config('marketplaces', []) as $key => $marketplace)
                                    <option value="{{ $key }}" @selected($marketplaceValue === $key)
                                        @disabled(! in_array($key, $allowedMarketplaces, true))>
                                        {{ __($marketplace['label']) }}
                                    </option>
                                @endforeach
                            </select>
                            <x-svg.chevron-down class="pointer-events-none absolute end-3 top-1/2 size-4 -translate-y-1/2 text-gray-500 dark:text-gray-400" />
                        </span>
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.stores.marketplaceHint') }}</p>
                        @if (! $identityLocked && ($marketplaceLimit ?? null) !== null)
                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                {{ __('mypolka.stores.marketplaceLimitHint', ['limit' => $marketplaceLimit]) }}
                            </p>
                        @endif
                        @error('marketplace')
                            <x-ui.field.error>{{ $message }}</x-ui.field.error>
                        @enderror
                    </x-ui.field>

                </div>

                <div class="space-y-5 border-t border-gray-100 pt-6 dark:border-gray-800">
                    <div>
                        <div class="flex items-center gap-2">
                            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                                {{ __('mypolka.stores.connectionTitle') }}
                            </h2>
                            <x-ui.info-tip :text="__('mypolka.stores.connectionSubtitle')" />
                        </div>
                    </div>

                    @if ($isEdit && $store?->usesRealData())
                        <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-800 dark:bg-white/3">
                            <div class="flex flex-wrap items-center gap-2">
                                <x-ui.badge variant="light" :color="$store->connectionStatusColor()" size="sm">
                                    {{ $store->connectionStatusLabel() }}
                                </x-ui.badge>
                                @if ($store->ozon_company_name)
                                    <span class="truncate text-sm font-medium text-gray-700 dark:text-gray-200">
                                        {{ $store->ozon_company_name }}
                                    </span>
                                @endif
                            </div>
                            @if ($store->connection_status === 'error' && $store->connection_error)
                                <p class="mt-2 line-clamp-2 text-xs text-error-600 dark:text-error-500">
                                    {{ $store->connection_error }}
                                </p>
                            @endif
                            <div class="mt-2 flex flex-wrap items-center gap-2">
                                <x-ui.badge variant="light" :color="$store->performanceConnectionStatusColor()" size="sm">
                                    {{ __('mypolka.stores.performanceTitle') }}: {{ $store->performanceConnectionStatusLabel() }}
                                </x-ui.badge>
                            </div>
                            @if ($store->performance_connection_status === 'error'
                                && $store->performance_connection_error
                                && $store->hasPerformanceCredentials())
                                <p class="mt-1 line-clamp-2 text-xs text-error-600 dark:text-error-500">
                                    {{ $store->performance_connection_error }}
                                </p>
                            @endif
                            @if ($store->connection_checked_at)
                                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                                    {{ __('mypolka.stores.connection.checkedAt') }}:
                                    {{ \App\Support\Format::dateTime($store->connection_checked_at) }}
                                </p>
                            @endif
                            <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 border-t border-gray-200 pt-3 text-xs sm:grid-cols-3 dark:border-gray-800">
                                <div>
                                    <dt class="text-gray-400 dark:text-gray-500">{{ __('mypolka.stores.connection.subscription') }}</dt>
                                    <dd class="mt-0.5 font-medium text-gray-700 dark:text-gray-300">{{ $store->subscription_type ?: '—' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-gray-400 dark:text-gray-500">{{ __('mypolka.stores.connection.currency') }}</dt>
                                    <dd class="mt-0.5 font-medium text-gray-700 dark:text-gray-300">{{ $store->currency_code ?: '—' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-gray-400 dark:text-gray-500">{{ __('mypolka.stores.connection.keyExpires') }}</dt>
                                    <dd class="mt-0.5 font-medium {{ $store->api_key_expires_at?->isPast() ? 'text-error-600 dark:text-error-500' : 'text-gray-700 dark:text-gray-300' }}">
                                        {{ $store->api_key_expires_at ? \App\Support\Format::dateTime($store->api_key_expires_at) : '—' }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-gray-400 dark:text-gray-500">{{ __('mypolka.stores.connection.rolesChecked') }}</dt>
                                    <dd class="mt-0.5 font-medium text-gray-700 dark:text-gray-300">
                                        {{ $store->roles_checked_at ? \App\Support\Format::dateTime($store->roles_checked_at) : '—' }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-gray-400 dark:text-gray-500">{{ __('mypolka.stores.connection.methodsCount') }}</dt>
                                    <dd class="mt-0.5 font-medium text-gray-700 dark:text-gray-300">
                                        {{ is_array($store->api_methods) ? count($store->api_methods) : '—' }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-gray-400 dark:text-gray-500">{{ __('mypolka.stores.connection.reviewRead') }}</dt>
                                    <dd class="mt-0.5 font-medium {{ $store->reviewReadAvailable() === true ? 'text-success-600 dark:text-success-500' : 'text-gray-700 dark:text-gray-300' }}">
                                        @if ($store->reviewReadAvailable() === null)
                                            {{ __('mypolka.stores.connection.unknown') }}
                                        @elseif ($store->reviewReadAvailable())
                                            {{ __('mypolka.stores.connection.available') }}
                                        @else
                                            {{ __('mypolka.stores.connection.notAvailable') }}
                                        @endif
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-gray-400 dark:text-gray-500">{{ __('mypolka.stores.connection.reviewReply') }}</dt>
                                    <dd class="mt-0.5 font-medium {{ $store->reviewReplyAvailable() === true ? 'text-success-600 dark:text-success-500' : 'text-gray-700 dark:text-gray-300' }}">
                                        @if ($store->reviewReplyAvailable() === null)
                                            {{ __('mypolka.stores.connection.unknown') }}
                                        @elseif ($store->reviewReplyAvailable())
                                            {{ __('mypolka.stores.connection.available') }}
                                        @else
                                            {{ __('mypolka.stores.connection.notAvailable') }}
                                        @endif
                                    </dd>
                                </div>
                            </dl>
                            @if ($store->api_key_expires_at?->isPast())
                                <p class="mt-2 text-xs text-error-600 dark:text-error-500">
                                    {{ __('mypolka.stores.connection.keyExpired') }}
                                </p>
                            @endif
                            @if ($store->reviews_unavailable)
                                <p class="mt-2 text-xs text-warning-600 dark:text-warning-500">
                                    {{ __('mypolka.stores.connection.reviewsUnavailable') }}:
                                    {{ SyncErrorCategory::labelFor($store->reviews_unavailable_reason) }}
                                </p>
                            @endif
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                @if ($store->last_synced_at)
                                    {{ __('mypolka.stores.syncCatalog.lastSynced') }}:
                                    {{ \App\Support\Format::dateTime($store->last_synced_at) }}
                                @else
                                    {{ __('mypolka.stores.syncCatalog.neverSynced') }}
                                @endif
                            </p>
                            @php($syncRun = $store->latestSyncRun)
                            @if ($syncRun)
                                <div class="mt-2 flex flex-wrap items-center gap-2">
                                    <x-ui.badge variant="light" :color="$syncRun->statusColor()" size="sm">
                                        {{ $syncRun->statusLabel() }}
                                    </x-ui.badge>
                                    <span class="text-xs text-gray-500 dark:text-gray-400">
                                        {{ $syncRun->typeLabel() }} · {{ $syncRun->modeLabel() }}
                                        @if ($syncRun->records > 0)
                                            · {{ __('mypolka.sync.records', ['count' => \App\Support\Format::number($syncRun->records)]) }}
                                        @endif
                                    </span>
                                </div>
                                @if ($syncRun->finished_at)
                                    <p class="mt-1 text-xs text-gray-400 dark:text-gray-500">
                                        {{ \App\Support\Format::dateTime($syncRun->finished_at) }}
                                    </p>
                                @endif
                                @if ($syncRun->error)
                                    <p class="mt-1 line-clamp-2 text-xs text-error-600 dark:text-error-500">
                                        {{ $syncRun->error }}
                                    </p>
                                @endif
                            @endif
                            <div class="mt-3">
                                <x-ui.button as="a" :href="route('stores.operations', $store)" variant="outline" size="xs">
                                    {{ __('mypolka.stores.operations.button') }}
                                </x-ui.button>
                            </div>
                        </div>
                    @endif

                    <div class="grid grid-cols-1 gap-5">
                        <x-ui.field data-invalid="{{ $errors->has('api_key') ? 'true' : 'false' }}" class="gap-1.5"
                            x-show="requires('api_key')">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <x-ui.field.label for="api_key">{{ __('mypolka.fields.api_key') }}</x-ui.field.label>
                                    <x-ui.info-tip
                                        :text="$store?->hasApiKey() ? __('mypolka.stores.apiKeySavedHint') : __('mypolka.stores.apiKeyHint')" />
                                </div>
                                @if ($store?->hasApiKey())
                                    <x-ui.badge variant="light" color="success" size="sm">
                                        {{ __('mypolka.stores.credentialSaved') }}
                                    </x-ui.badge>
                                @endif
                            </div>
                            <x-form.icon-input icon="key" id="api_key" name="api_key" type="password" value=""
                                autocomplete="new-password" spellcheck="false"
                                placeholder="{{ __('mypolka.stores.apiKeyPlaceholder') }}"
                                x-bind:disabled="! requires('api_key')"
                                aria-invalid="{{ $errors->has('api_key') ? 'true' : 'false' }}" />
                            @error('api_key')
                                <x-ui.field.error>{{ $message }}</x-ui.field.error>
                            @enderror
                        </x-ui.field>

                        <x-ui.field data-invalid="{{ $errors->has('client_id') ? 'true' : 'false' }}" class="gap-1.5"
                            x-show="requires('client_id')" x-cloak>
                            <div class="flex items-center gap-2">
                                <x-ui.field.label for="client_id">{{ __('mypolka.fields.client_id') }}</x-ui.field.label>
                                <x-ui.info-tip :text="__('mypolka.stores.clientIdHint')" />
                            </div>
                            <x-form.icon-input icon="globe" id="client_id" name="client_id" type="text"
                                value="{{ old('client_id', $store?->client_id) }}" autocomplete="off" spellcheck="false"
                                placeholder="{{ __('mypolka.stores.clientIdPlaceholder') }}"
                                x-bind:disabled="! requires('client_id')"
                                aria-invalid="{{ $errors->has('client_id') ? 'true' : 'false' }}" />
                            @error('client_id')
                                <x-ui.field.error>{{ $message }}</x-ui.field.error>
                            @enderror
                        </x-ui.field>
                    </div>
                </div>

                <div class="space-y-5 border-t border-gray-100 pt-6 dark:border-gray-800"
                    x-show="marketplace === 'ozon'" x-cloak>
                    <div>
                        <div class="flex items-center gap-2">
                            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                                {{ __('mypolka.stores.performanceTitle') }}
                            </h2>
                            <x-ui.info-tip :text="__('mypolka.stores.performanceSubtitle')" />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        <x-ui.field data-invalid="{{ $errors->has('performance_client_id') ? 'true' : 'false' }}"
                            class="gap-1.5">
                            <div class="flex items-center gap-2">
                                <x-ui.field.label for="performance_client_id">
                                    {{ __('mypolka.fields.performance_client_id') }}
                                </x-ui.field.label>
                                <x-ui.info-tip :text="__('mypolka.stores.performanceClientIdHint')" />
                            </div>
                            <x-form.icon-input icon="globe" id="performance_client_id" name="performance_client_id" type="text"
                                value="{{ old('performance_client_id', $store?->performance_client_id) }}"
                                autocomplete="off" spellcheck="false"
                                placeholder="{{ __('mypolka.stores.performanceClientIdPlaceholder') }}"
                                x-bind:disabled="marketplace !== 'ozon'"
                                aria-invalid="{{ $errors->has('performance_client_id') ? 'true' : 'false' }}" />
                            @error('performance_client_id')
                                <x-ui.field.error>{{ $message }}</x-ui.field.error>
                            @enderror
                        </x-ui.field>

                        <x-ui.field data-invalid="{{ $errors->has('performance_client_secret') ? 'true' : 'false' }}"
                            class="gap-1.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <x-ui.field.label for="performance_client_secret">
                                        {{ __('mypolka.fields.performance_client_secret') }}
                                    </x-ui.field.label>
                                    <x-ui.info-tip
                                        :text="$store?->hasPerformanceClientSecret()
                                            ? __('mypolka.stores.performanceClientSecretSavedHint')
                                            : __('mypolka.stores.performanceClientSecretHint')" />
                                </div>
                                @if ($store?->hasPerformanceClientSecret())
                                    <x-ui.badge variant="light" color="success" size="sm">
                                        {{ __('mypolka.stores.credentialSaved') }}
                                    </x-ui.badge>
                                @endif
                            </div>
                            <x-form.icon-input icon="lock" id="performance_client_secret" name="performance_client_secret"
                                type="password" value="" autocomplete="new-password" spellcheck="false"
                                placeholder="{{ __('mypolka.stores.performanceClientSecretPlaceholder') }}"
                                x-bind:disabled="marketplace !== 'ozon'"
                                aria-invalid="{{ $errors->has('performance_client_secret') ? 'true' : 'false' }}" />
                            @error('performance_client_secret')
                                <x-ui.field.error>{{ $message }}</x-ui.field.error>
                            @enderror
                        </x-ui.field>
                    </div>
                </div>

                <div class="flex flex-col-reverse gap-3 border-t border-gray-100 pt-6 sm:flex-row sm:items-center sm:justify-end dark:border-gray-800">
                    <x-ui.button as="a" :href="route('stores.index')" variant="outline">
                        {{ __('mypolka.stores.back') }}
                    </x-ui.button>
                    @if (! $isEdit || $store?->data_source !== 'demo')
                        <x-ui.button type="submit" name="check" value="1" variant="outline"
                            x-show="marketplace === 'ozon' || marketplace === 'wildberries'" x-cloak>
                            {{ __('mypolka.stores.connection.saveAndCheck') }}
                        </x-ui.button>
                    @endif
                    <x-ui.button type="submit">
                        {{ __('mypolka.stores.save') }}
                    </x-ui.button>
                </div>
            </form>
        </x-ui.card>
    </div>
@endsection
