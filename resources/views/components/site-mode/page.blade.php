@props(['mode'])

@php
    $title = __('mypolka.site_mode.'.$mode.'.title');
    $message = __('mypolka.site_mode.'.$mode.'.message');
@endphp

<div class="relative flex min-h-screen flex-col items-center justify-center overflow-hidden bg-gray-50 px-4 py-10 dark:bg-gray-900">
    <div class="absolute end-4 top-4 z-20 flex items-center gap-2">
        <x-locale-switcher />
        <x-ui.button type="button" variant="outline" size="icon" class="size-10 rounded-full"
            aria-label="{{ __('mypolka.nav.theme') }}" x-on:click="$store.theme.toggle()">
            <x-svg.sun class="hidden size-5 dark:block" />
            <x-svg.moon class="size-5 dark:hidden" />
        </x-ui.button>
    </div>

    <x-common.common-grid-shape />

    <div class="relative z-10 mx-auto w-full max-w-xl text-center">
        <x-brand.logo class="mx-auto mb-8" />
        <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-brand-500 dark:text-brand-400">
            {{ __('mypolka.site_mode.'.$mode.'.eyebrow') }}
        </p>
        <h1 class="mt-3 text-3xl font-bold text-gray-800 dark:text-white/90 sm:text-4xl">
            {{ $title }}
        </h1>
        <p class="mx-auto mt-4 max-w-lg text-base leading-7 text-gray-500 dark:text-gray-400">
            {{ $message }}
        </p>
        <x-ui.button type="button" class="mt-8" x-on:click="window.location.reload()">
            {{ __('mypolka.site_mode.refresh') }}
        </x-ui.button>
    </div>

    <p class="absolute bottom-6 start-1/2 -translate-x-1/2 text-center text-sm text-gray-500 rtl:translate-x-1/2 dark:text-gray-400">
        &copy; {{ date('Y') }} myPolka
    </p>
</div>
