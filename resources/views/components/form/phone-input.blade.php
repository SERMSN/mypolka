@props([
    'name',
    'id' => null,
    'value' => null,
    'allowEmail' => false,
    'readonly' => false,
    'disabled' => false,
    'groupClass' => null,
])

@php
    $id ??= $name;
    $initial = old($name, $value) ?? '';
    $isReadonly = (bool) $readonly;
    $isDisabled = (bool) $disabled;
    $countries = config('phone.countries', []);
    $defaultCountry = config('phone.default_country', 'RU');
    $groupClass ??= $isReadonly ? 'bg-gray-50 dark:bg-white/5' : null;
@endphp

<div x-data="phoneInput({
    value: @js((string) $initial),
    country: @js($defaultCountry),
    allowEmail: @js((bool) $allowEmail),
    countries: @js($countries),
})">
    <x-ui.input-group class="{{ $groupClass }}">
        <div x-show="! emailMode" class="flex h-full shrink-0 items-center border-e border-gray-200 ps-3.5 pe-1 dark:border-gray-700">
            <x-svg.phone class="size-5 shrink-0 text-gray-500 dark:text-gray-400" />
            <span class="relative flex h-full items-center">
                <select x-model="country" x-on:change="onCountryChange()"
                    @disabled($isReadonly || $isDisabled)
                    aria-label="{{ __('mypolka.fields.country_code') }}"
                    class="h-full cursor-pointer appearance-none bg-transparent pe-5 ps-1 text-sm font-medium text-gray-700 focus:outline-hidden disabled:cursor-not-allowed disabled:text-gray-400 dark:text-gray-300 dark:disabled:text-gray-500">
                    @foreach ($countries as $item)
                        <option value="{{ $item['code'] }}" @selected($item['code'] === $defaultCountry)>
                            {{ $item['code'] }}
                        </option>
                    @endforeach
                </select>
                <x-svg.chevron-down class="pointer-events-none absolute end-0.5 top-1/2 size-3.5 -translate-y-1/2 text-gray-500 dark:text-gray-400" />
            </span>
        </div>

        <div x-show="emailMode" x-cloak class="flex h-full shrink-0 items-center ps-3.5 pe-1 text-gray-500 dark:text-gray-400">
            <x-svg.envelope class="size-5" />
        </div>

        <x-ui.input-group.input :type="$allowEmail ? 'text' : 'tel'" id="{{ $id }}" name="{{ $name }}"
            value="{{ $initial }}" x-ref="input" x-on:input="onInput($event)"
            x-bind:inputmode="emailMode ? 'email' : 'tel'"
            {{ $attributes->except(['id', 'name', 'value']) }}
            :readonly="$isReadonly" :disabled="$isDisabled" />
    </x-ui.input-group>
</div>
