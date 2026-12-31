@props(['code'])

@php
    $title = __('mypolka.errors.'.$code.'.title');
    $message = __('mypolka.errors.'.$code.'.message');
@endphp

<div class="relative flex min-h-screen flex-col items-center justify-center overflow-hidden bg-gray-50 px-4 py-10 dark:bg-gray-900">
    <x-common.common-grid-shape />

    <div class="relative z-10 mx-auto w-full max-w-xl text-center">
        <x-brand.logo class="mx-auto mb-8" />
        <p class="text-[96px] font-bold leading-none text-brand-500 sm:text-[140px]">{{ $code }}</p>
        <h1 class="mt-4 text-2xl font-bold text-gray-800 dark:text-white/90 sm:text-3xl">
            {{ $title }}
        </h1>
        <p class="mx-auto mt-3 max-w-lg text-base leading-7 text-gray-500 dark:text-gray-400">
            {{ $message }}
        </p>
        <x-ui.button as="a" :href="route('home')" size="lg" class="mt-8">
            {{ __('mypolka.errors.back_home') }}
        </x-ui.button>
    </div>

    <p class="absolute bottom-6 start-1/2 -translate-x-1/2 text-center text-sm text-gray-500 rtl:translate-x-1/2 dark:text-gray-400">
        &copy; {{ date('Y') }} myPolka
    </p>
</div>
