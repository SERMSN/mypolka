@props(['icon' => null, 'type' => 'text', 'groupClass' => null])

@php
    $isPassword = $type === 'password';
    $iconComponent = $icon ? 'svg.'.$icon : null;

    $groupClass ??= $attributes->boolean('readonly') ? 'bg-gray-50 dark:bg-white/5' : null;
@endphp

<div @if ($isPassword) x-data="{ showPassword: false }" @endif>
    <x-ui.input-group class="{{ $groupClass }}">
        @if ($iconComponent)
            <x-ui.input-group.addon class="ps-4 pe-2">
                <x-dynamic-component :component="$iconComponent" class="size-5 text-gray-500 dark:text-gray-400" />
            </x-ui.input-group.addon>
        @endif

        @if ($isPassword)
            <x-ui.input-group.input type="password" x-bind:type="showPassword ? 'text' : 'password'"
                {{ $attributes->except('type') }} />

            <x-ui.input-group.addon align="inline-end" class="ps-2 pe-4 has-[>button]:me-0">
                <x-ui.input-group.button size="icon-xs" variant="ghost" x-on:click="showPassword = !showPassword"
                    aria-label="{{ __('mypolka.common.showPassword') }}"
                    x-bind:aria-label="showPassword ? {{ \Illuminate\Support\Js::from(__('mypolka.common.hidePassword')) }} : {{ \Illuminate\Support\Js::from(__('mypolka.common.showPassword')) }}">
                    <x-svg.eye x-show="! showPassword" class="size-5" />
                    <x-svg.eye-close x-show="showPassword" x-cloak class="size-5" />
                </x-ui.input-group.button>
            </x-ui.input-group.addon>
        @else
            <x-ui.input-group.input :type="$type" {{ $attributes->except('type') }} />
        @endif
    </x-ui.input-group>
</div>
