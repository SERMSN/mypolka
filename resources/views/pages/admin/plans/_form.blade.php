@php
    $name = is_array($plan->name) ? $plan->name : [];
    $description = is_array($plan->description) ? $plan->description : [];
@endphp

<form method="POST"
    action="{{ $plan->exists ? route('admin.plans.update', $plan) : route('admin.plans.store') }}"
    class="space-y-6">
    @csrf
    @if ($plan->exists)
        @method('PATCH')
    @endif

    <x-ui.card class="gap-5 rounded-2xl p-5 lg:p-6">
        <div>
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                {{ __('mypolka.admin.plans.sections.main') }}
            </h2>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                {{ __('mypolka.admin.plans.sections.mainHint') }}
            </p>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            @if ($plan->exists)
                <x-ui.field class="gap-1.5">
                    <x-ui.field.label for="plan-code">{{ __('mypolka.admin.plans.fields.code') }}</x-ui.field.label>
                    <x-ui.input id="plan-code" value="{{ $plan->code }}" disabled />
                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.plans.helpers.codeImmutable') }}</p>
                </x-ui.field>
            @else
                <x-ui.field class="gap-1.5">
                    <x-ui.field.label for="plan-code">
                        {{ __('mypolka.admin.plans.fields.code') }} <span class="text-error-500">*</span>
                    </x-ui.field.label>
                    <x-ui.input id="plan-code" name="code" value="{{ old('code') }}" required maxlength="50"
                        placeholder="{{ __('mypolka.admin.plans.fields.codePlaceholder') }}"
                        aria-invalid="{{ $errors->has('code') ? 'true' : 'false' }}" />
                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.plans.helpers.code') }}</p>
                    @error('code')
                        <x-ui.field.error>{{ $message }}</x-ui.field.error>
                    @enderror
                </x-ui.field>
            @endif

            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="plan-sort-order">{{ __('mypolka.admin.plans.fields.sortOrder') }}</x-ui.field.label>
                <x-ui.input id="plan-sort-order" name="sort_order" type="number" min="0" max="10000" required
                    value="{{ old('sort_order', $plan->sort_order) }}"
                    aria-invalid="{{ $errors->has('sort_order') ? 'true' : 'false' }}" />
                @error('sort_order')
                    <x-ui.field.error>{{ $message }}</x-ui.field.error>
                @enderror
            </x-ui.field>

            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="plan-name-ru">
                    {{ __('mypolka.admin.plans.fields.nameRu') }} <span class="text-error-500">*</span>
                </x-ui.field.label>
                <x-ui.input id="plan-name-ru" name="name[ru]" value="{{ old('name.ru', $name['ru'] ?? '') }}" required
                    maxlength="255" aria-invalid="{{ $errors->has('name.ru') ? 'true' : 'false' }}" />
                @error('name.ru')
                    <x-ui.field.error>{{ $message }}</x-ui.field.error>
                @enderror
            </x-ui.field>

            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="plan-name-en">
                    {{ __('mypolka.admin.plans.fields.nameEn') }} <span class="text-error-500">*</span>
                </x-ui.field.label>
                <x-ui.input id="plan-name-en" name="name[en]" value="{{ old('name.en', $name['en'] ?? '') }}" required
                    maxlength="255" aria-invalid="{{ $errors->has('name.en') ? 'true' : 'false' }}" />
                @error('name.en')
                    <x-ui.field.error>{{ $message }}</x-ui.field.error>
                @enderror
            </x-ui.field>

            <x-ui.field class="gap-1.5 sm:col-span-2">
                <x-ui.field.label for="plan-description-ru">{{ __('mypolka.admin.plans.fields.descriptionRu') }}</x-ui.field.label>
                <x-ui.textarea id="plan-description-ru" name="description[ru]" rows="2"
                    aria-invalid="{{ $errors->has('description.ru') ? 'true' : 'false' }}">{{ old('description.ru', $description['ru'] ?? '') }}</x-ui.textarea>
                @error('description.ru')
                    <x-ui.field.error>{{ $message }}</x-ui.field.error>
                @enderror
            </x-ui.field>

            <x-ui.field class="gap-1.5 sm:col-span-2">
                <x-ui.field.label for="plan-description-en">{{ __('mypolka.admin.plans.fields.descriptionEn') }}</x-ui.field.label>
                <x-ui.textarea id="plan-description-en" name="description[en]" rows="2"
                    aria-invalid="{{ $errors->has('description.en') ? 'true' : 'false' }}">{{ old('description.en', $description['en'] ?? '') }}</x-ui.textarea>
                @error('description.en')
                    <x-ui.field.error>{{ $message }}</x-ui.field.error>
                @enderror
            </x-ui.field>
        </div>
    </x-ui.card>

    <x-ui.card class="gap-5 rounded-2xl p-5 lg:p-6">
        <div>
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                {{ __('mypolka.admin.plans.sections.priceAndLimits') }}
            </h2>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                {{ __('mypolka.admin.plans.sections.priceAndLimitsHint') }}
            </p>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="plan-price">
                    {{ __('mypolka.admin.plans.fields.price') }} <span class="text-error-500">*</span>
                </x-ui.field.label>
                <x-ui.input id="plan-price" name="price_monthly" type="number" step="0.01" min="0" max="999999.99" required
                    value="{{ old('price_monthly', $plan->price_monthly) }}"
                    aria-invalid="{{ $errors->has('price_monthly') ? 'true' : 'false' }}" />
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.plans.helpers.price') }}</p>
                @error('price_monthly')
                    <x-ui.field.error>{{ $message }}</x-ui.field.error>
                @enderror
            </x-ui.field>

            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="plan-max-stores">
                    {{ __('mypolka.admin.plans.fields.maxStores') }} <span class="text-error-500">*</span>
                </x-ui.field.label>
                <x-ui.input id="plan-max-stores" name="max_stores" type="number" min="0" max="1000" required
                    value="{{ old('max_stores', $plan->max_stores) }}"
                    aria-invalid="{{ $errors->has('max_stores') ? 'true' : 'false' }}" />
                @error('max_stores')
                    <x-ui.field.error>{{ $message }}</x-ui.field.error>
                @enderror
            </x-ui.field>

            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="plan-max-marketplaces">
                    {{ __('mypolka.admin.plans.fields.maxMarketplaces') }} <span class="text-error-500">*</span>
                </x-ui.field.label>
                <x-ui.input id="plan-max-marketplaces" name="max_marketplaces" type="number" min="0" max="100" required
                    value="{{ old('max_marketplaces', $plan->max_marketplaces) }}"
                    aria-invalid="{{ $errors->has('max_marketplaces') ? 'true' : 'false' }}" />
                @error('max_marketplaces')
                    <x-ui.field.error>{{ $message }}</x-ui.field.error>
                @enderror
            </x-ui.field>

            <x-ui.field class="gap-1.5">
                <x-ui.field.label for="plan-max-products">{{ __('mypolka.admin.plans.fields.maxProducts') }}</x-ui.field.label>
                <x-ui.input id="plan-max-products" name="max_products" type="number" min="0" max="1000000"
                    value="{{ old('max_products', $plan->max_products) }}"
                    placeholder="{{ __('mypolka.admin.plans.helpers.unlimited') }}"
                    aria-invalid="{{ $errors->has('max_products') ? 'true' : 'false' }}" />
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.plans.helpers.maxProducts') }}</p>
                @error('max_products')
                    <x-ui.field.error>{{ $message }}</x-ui.field.error>
                @enderror
            </x-ui.field>
        </div>
    </x-ui.card>

    <x-ui.card class="gap-5 rounded-2xl p-5 lg:p-6">
        <div>
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                {{ __('mypolka.admin.plans.sections.availability') }}
            </h2>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" @checked((bool) old('is_active', $plan->is_active))
                    class="mt-0.5 size-4 rounded border-gray-300 accent-brand-500 dark:border-gray-700 dark:bg-gray-900">
                <span>
                    <span class="block text-sm font-medium text-gray-800 dark:text-white/90">{{ __('mypolka.admin.plans.fields.isActive') }}</span>
                    <span class="mt-1 block text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.plans.helpers.isActive') }}</span>
                </span>
            </label>

            <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                <input type="hidden" name="is_public" value="0">
                <input type="checkbox" name="is_public" value="1" @checked((bool) old('is_public', $plan->is_public))
                    class="mt-0.5 size-4 rounded border-gray-300 accent-brand-500 dark:border-gray-700 dark:bg-gray-900">
                <span>
                    <span class="block text-sm font-medium text-gray-800 dark:text-white/90">{{ __('mypolka.admin.plans.fields.isPublic') }}</span>
                    <span class="mt-1 block text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.plans.helpers.isPublic') }}</span>
                </span>
            </label>
        </div>
        @error('is_active')
            <x-ui.field.error>{{ $message }}</x-ui.field.error>
        @enderror
        @error('is_public')
            <x-ui.field.error>{{ $message }}</x-ui.field.error>
        @enderror
    </x-ui.card>

    <div class="flex flex-wrap items-center gap-3">
        <x-ui.button type="submit">
            {{ $plan->exists ? __('mypolka.admin.plans.save') : __('mypolka.admin.plans.create') }}
        </x-ui.button>
        <a href="{{ route('admin.plans.index') }}"
            class="inline-flex h-10 items-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5">
            {{ __('mypolka.admin.plans.cancel') }}
        </a>
    </div>
</form>
