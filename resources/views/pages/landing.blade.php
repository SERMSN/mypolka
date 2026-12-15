@extends('layouts.fullscreen-layout')

@php
    $isAuthenticated = auth()->check();
    $features = [
        ['icon' => 'bar-chart', 'key' => 'revenue'],
        ['icon' => 'table', 'key' => 'orders'],
        ['icon' => 'calendar', 'key' => 'months'],
        ['icon' => 'target', 'key' => 'marketplaces'],
        ['icon' => 'user-circle', 'key' => 'profile'],
        ['icon' => 'moon', 'key' => 'themes'],
    ];
    $steps = ['create', 'explore', 'decide'];
    $marketplaces = collect(config('marketplaces'))
        ->map(fn ($marketplace, $key) => [
            'key' => $key,
            'label' => $marketplace['label'],
            'dot' => $marketplace['dot_class'],
            'color' => $marketplace['color'],
        ])
        ->values();
@endphp

@section('content')
    <div class="min-h-screen bg-white text-gray-900 dark:bg-gray-900 dark:text-white">
        <header class="sticky top-0 z-50 border-b border-gray-200/80 bg-white/90 backdrop-blur-md dark:border-gray-800 dark:bg-gray-900/90"
            x-data="{ open: false }">
            <div class="mx-auto flex h-20 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                <x-brand.logo />

                <nav class="hidden items-center gap-8 lg:flex" aria-label="{{ __('mypolka.nav.primary') }}">
                    <a href="#features"
                        class="text-theme-sm font-medium text-gray-600 transition-colors hover:text-brand-500 dark:text-gray-400 dark:hover:text-brand-400">
                        {{ __('mypolka.nav.features') }}
                    </a>
                    <a href="#how-it-works"
                        class="text-theme-sm font-medium text-gray-600 transition-colors hover:text-brand-500 dark:text-gray-400 dark:hover:text-brand-400">
                        {{ __('mypolka.nav.howItWorks') }}
                    </a>
                </nav>

                <div class="flex items-center gap-2 sm:gap-3">
                    <x-locale-switcher />

                    <x-ui.button variant="outline" size="icon" aria-label="{{ __('mypolka.nav.theme') }}"
                        @click="$store.theme.toggle()">
                        <x-svg.sun class="hidden size-5 dark:block" />
                        <x-svg.moon class="size-5 dark:hidden" />
                    </x-ui.button>

                    <div class="hidden items-center gap-2 sm:flex">
                        @if ($isAuthenticated)
                            <x-ui.button as="a" href="{{ route('dashboard') }}">
                                {{ __('mypolka.nav.dashboard') }}
                            </x-ui.button>
                        @else
                            <x-ui.button as="a" href="{{ route('login') }}" variant="ghost">
                                {{ __('mypolka.nav.signIn') }}
                            </x-ui.button>
                            <x-ui.button as="a" href="{{ route('register') }}">
                                {{ __('mypolka.nav.signUp') }}
                            </x-ui.button>
                        @endif
                    </div>

                    <button type="button"
                        class="inline-flex size-10 items-center justify-center rounded-lg border border-gray-200 text-gray-600 transition-colors hover:bg-gray-50 lg:hidden dark:border-gray-800 dark:text-gray-300 dark:hover:bg-white/5"
                        x-on:click="open = !open" x-bind:aria-expanded="open ? 'true' : 'false'"
                        aria-controls="mobile-navigation" aria-label="{{ __('mypolka.nav.menu') }}">
                        <x-svg.menu x-show="!open" class="size-5" />
                        <x-svg.x x-show="open" class="size-5" />
                    </button>
                </div>
            </div>

            <div id="mobile-navigation" x-show="open" x-cloak
                class="border-t border-gray-200 bg-white px-4 py-4 lg:hidden dark:border-gray-800 dark:bg-gray-900">
                <nav class="mx-auto flex max-w-7xl flex-col gap-1" aria-label="{{ __('mypolka.nav.primary') }}">
                    <a href="#features" x-on:click="open = false"
                        class="rounded-lg px-3 py-2.5 text-sm font-medium text-gray-700 transition-colors hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-white/5">
                        {{ __('mypolka.nav.features') }}
                    </a>
                    <a href="#how-it-works" x-on:click="open = false"
                        class="rounded-lg px-3 py-2.5 text-sm font-medium text-gray-700 transition-colors hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-white/5">
                        {{ __('mypolka.nav.howItWorks') }}
                    </a>

                    <div class="mt-2 flex flex-col gap-2 border-t border-gray-100 pt-3 dark:border-gray-800">
                        @if ($isAuthenticated)
                            <x-ui.button as="a" href="{{ route('dashboard') }}" class="w-full">
                                {{ __('mypolka.nav.dashboard') }}
                            </x-ui.button>
                            <x-ui.button as="a" href="{{ route('profile.edit') }}" variant="outline" class="w-full">
                                {{ __('mypolka.nav.profile') }}
                            </x-ui.button>
                        @else
                            <x-ui.button as="a" href="{{ route('login') }}" variant="outline" class="w-full">
                                {{ __('mypolka.nav.signIn') }}
                            </x-ui.button>
                            <x-ui.button as="a" href="{{ route('register') }}" class="w-full">
                                {{ __('mypolka.nav.signUp') }}
                            </x-ui.button>
                        @endif
                    </div>
                </nav>
            </div>
        </header>

        <section class="relative overflow-hidden">
            <x-common.common-grid-shape />
            <div class="relative z-1 mx-auto grid max-w-7xl items-center gap-12 px-4 py-16 sm:px-6 lg:grid-cols-2 lg:gap-16 lg:px-8 lg:py-24">
                <div>
                    <span class="inline-flex items-center gap-2 rounded-full border border-brand-100 bg-brand-50 px-3 py-1 text-xs font-medium text-brand-600 dark:border-brand-500/20 dark:bg-brand-500/10 dark:text-brand-400">
                        <span class="size-1.5 rounded-full bg-brand-500"></span>
                        {{ __('mypolka.landing.badge') }}
                    </span>

                    <h1 class="mt-6 text-title-md font-semibold tracking-tight text-gray-900 lg:text-title-xl dark:text-white">
                        {{ __('mypolka.landing.title') }}
                        <span class="block text-brand-500 dark:text-brand-400">{{ __('mypolka.landing.titleAccent') }}</span>
                    </h1>

                    <p class="mt-6 max-w-xl text-base leading-7 text-gray-500 dark:text-gray-400">
                        {{ __('mypolka.landing.subtitle') }}
                    </p>

                    <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                        @if ($isAuthenticated)
                            <x-ui.button as="a" href="{{ route('dashboard') }}" size="lg">
                                {{ __('mypolka.nav.dashboard') }}
                                <x-svg.arrow-right class="size-4 rtl:rotate-180" />
                            </x-ui.button>
                            <x-ui.button as="a" href="{{ route('profile.edit') }}" size="lg" variant="outline">
                                {{ __('mypolka.nav.profile') }}
                            </x-ui.button>
                        @else
                            <x-ui.button as="a" href="{{ route('register') }}" size="lg">
                                {{ __('mypolka.landing.primaryCta') }}
                                <x-svg.arrow-right class="size-4 rtl:rotate-180" />
                            </x-ui.button>
                            <x-ui.button as="a" href="{{ route('login') }}" size="lg" variant="outline">
                                {{ __('mypolka.nav.signIn') }}
                            </x-ui.button>
                        @endif
                    </div>

                    <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">{{ __('mypolka.landing.note') }}</p>

                    <div class="mt-8 flex flex-wrap items-center gap-x-6 gap-y-3 text-sm text-gray-500 dark:text-gray-400">
                        <span class="inline-flex items-center gap-2">
                            <x-svg.check-circle class="size-4 text-success-500" />
                            {{ __('mypolka.landing.checks.revenue') }}
                        </span>
                        <span class="inline-flex items-center gap-2">
                            <x-svg.check-circle class="size-4 text-success-500" />
                            {{ __('mypolka.landing.checks.orders') }}
                        </span>
                        <span class="inline-flex items-center gap-2">
                            <x-svg.check-circle class="size-4 text-success-500" />
                            {{ __('mypolka.landing.checks.themes') }}
                        </span>
                    </div>
                </div>

                <x-main.landing.hero-preview />
            </div>
        </section>

        <section class="border-y border-gray-100 bg-gray-50/70 py-10 dark:border-gray-800 dark:bg-white/[0.02]">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <p class="text-center text-xs font-semibold tracking-[0.18em] text-gray-400 uppercase">
                    {{ __('mypolka.landing.marketplaces.title') }}
                </p>
                <div class="mt-5 flex flex-wrap items-center justify-center gap-3">
                    @foreach ($marketplaces as $marketplace)
                        <span class="inline-flex items-center gap-2 rounded-full border border-gray-200 bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-theme-xs dark:border-gray-800 dark:bg-white/3 dark:text-gray-300">
                            <span class="size-2 rounded-full {{ $marketplace['dot'] }}"></span>
                            {{ __($marketplace['label']) }}
                        </span>
                    @endforeach
                </div>
            </div>
        </section>

        <section id="features" class="py-16 lg:py-24">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div class="mx-auto max-w-2xl text-center">
                    <p class="text-xs font-semibold tracking-[0.18em] text-brand-500 uppercase dark:text-brand-400">
                        {{ __('mypolka.landing.features.eyebrow') }}
                    </p>
                    <h2 class="mt-3 text-title-md font-semibold tracking-tight text-gray-900 dark:text-white">
                        {{ __('mypolka.landing.features.title') }}
                    </h2>
                    <p class="mt-4 text-base leading-7 text-gray-500 dark:text-gray-400">
                        {{ __('mypolka.landing.features.subtitle') }}
                    </p>
                </div>

                <div class="mt-12 grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3">
                    @foreach ($features as $feature)
                        <x-ui.card class="h-full gap-4 transition-colors hover:border-brand-200 dark:hover:border-brand-500/30">
                            <div class="flex size-11 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-400">
                                <x-dynamic-component :component="'svg.' . $feature['icon']" class="size-5" />
                            </div>
                            <div>
                                <h3 class="text-title-sm font-semibold text-gray-900 dark:text-white">
                                    {{ __('mypolka.landing.features.items.' . $feature['key'] . '.title') }}
                                </h3>
                                <p class="mt-2 text-theme-sm text-gray-500 dark:text-gray-400">
                                    {{ __('mypolka.landing.features.items.' . $feature['key'] . '.text') }}
                                </p>
                            </div>
                        </x-ui.card>
                    @endforeach
                </div>
            </div>
        </section>

        <section id="how-it-works"
            class="border-y border-gray-100 bg-gray-50/70 py-16 lg:py-24 dark:border-gray-800 dark:bg-white/[0.02]">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div class="mx-auto max-w-2xl text-center">
                    <p class="text-xs font-semibold tracking-[0.18em] text-brand-500 uppercase dark:text-brand-400">
                        {{ __('mypolka.landing.how.eyebrow') }}
                    </p>
                    <h2 class="mt-3 text-title-md font-semibold tracking-tight text-gray-900 dark:text-white">
                        {{ __('mypolka.landing.how.title') }}
                    </h2>
                    <p class="mt-4 text-base leading-7 text-gray-500 dark:text-gray-400">
                        {{ __('mypolka.landing.how.subtitle') }}
                    </p>
                </div>

                <div class="mt-12 grid grid-cols-1 gap-6 lg:grid-cols-3">
                    @foreach ($steps as $step)
                        <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-theme-xs dark:border-gray-800 dark:bg-gray-900">
                            <span class="flex size-11 items-center justify-center rounded-full bg-brand-500 text-sm font-semibold text-white shadow-theme-xs">
                                {{ $loop->iteration }}
                            </span>
                            <h3 class="mt-5 text-title-sm font-semibold text-gray-900 dark:text-white">
                                {{ __('mypolka.landing.how.steps.' . $step . '.title') }}
                            </h3>
                            <p class="mt-2 text-theme-sm text-gray-500 dark:text-gray-400">
                                {{ __('mypolka.landing.how.steps.' . $step . '.text') }}
                            </p>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="py-16 lg:py-24">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div class="rounded-3xl bg-brand-950 px-6 py-12 text-center sm:px-12 lg:px-16 lg:py-16 dark:bg-brand-500/10 dark:ring-1 dark:ring-brand-500/20">
                    <h2 class="text-title-md font-semibold tracking-tight text-white">
                        {{ __('mypolka.landing.cta.title') }}
                    </h2>
                    <p class="mx-auto mt-4 max-w-xl text-base leading-7 text-gray-300 dark:text-gray-400">
                        {{ __('mypolka.landing.cta.subtitle') }}
                    </p>
                    <div class="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
                        @if ($isAuthenticated)
                            <x-ui.button as="a" href="{{ route('dashboard') }}" size="lg">
                                {{ __('mypolka.nav.dashboard') }}
                                <x-svg.arrow-right class="size-4 rtl:rotate-180" />
                            </x-ui.button>
                        @else
                            <x-ui.button as="a" href="{{ route('register') }}" size="lg">
                                {{ __('mypolka.landing.cta.button') }}
                                <x-svg.arrow-right class="size-4 rtl:rotate-180" />
                            </x-ui.button>
                            <x-ui.button as="a" href="{{ route('login') }}" size="lg" variant="outline"
                                class="border-white/20 bg-white/5 text-white hover:bg-white/10 hover:text-white dark:border-white/20 dark:bg-white/5 dark:text-white dark:hover:bg-white/10">
                                {{ __('mypolka.nav.signIn') }}
                            </x-ui.button>
                        @endif
                    </div>
                </div>
            </div>
        </section>

        <footer class="border-t border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
            <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
                <div class="flex flex-col gap-8 md:flex-row md:items-start md:justify-between">
                    <div class="max-w-sm">
                        <x-brand.logo />
                        <p class="mt-4 text-sm leading-6 text-gray-500 dark:text-gray-400">
                            {{ __('mypolka.landing.footer.tagline') }}
                        </p>
                    </div>

                    <div class="grid grid-cols-2 gap-8 sm:gap-16">
                        <div>
                            <h3 class="text-sm font-semibold text-gray-900 dark:text-white">
                                {{ __('mypolka.landing.footer.product') }}
                            </h3>
                            <ul class="mt-4 space-y-2 text-sm text-gray-500 dark:text-gray-400">
                                <li>
                                    <a href="#features" class="transition-colors hover:text-brand-500 dark:hover:text-brand-400">
                                        {{ __('mypolka.nav.features') }}
                                    </a>
                                </li>
                                <li>
                                    <a href="#how-it-works" class="transition-colors hover:text-brand-500 dark:hover:text-brand-400">
                                        {{ __('mypolka.nav.howItWorks') }}
                                    </a>
                                </li>
                            </ul>
                        </div>
                        <div>
                            <h3 class="text-sm font-semibold text-gray-900 dark:text-white">
                                {{ __('mypolka.landing.footer.account') }}
                            </h3>
                            <ul class="mt-4 space-y-2 text-sm text-gray-500 dark:text-gray-400">
                                @if ($isAuthenticated)
                                    <li>
                                        <a href="{{ route('dashboard') }}" class="transition-colors hover:text-brand-500 dark:hover:text-brand-400">
                                            {{ __('mypolka.nav.dashboard') }}
                                        </a>
                                    </li>
                                    <li>
                                        <a href="{{ route('profile.edit') }}" class="transition-colors hover:text-brand-500 dark:hover:text-brand-400">
                                            {{ __('mypolka.nav.profile') }}
                                        </a>
                                    </li>
                                @else
                                    <li>
                                        <a href="{{ route('login') }}" class="transition-colors hover:text-brand-500 dark:hover:text-brand-400">
                                            {{ __('mypolka.nav.signIn') }}
                                        </a>
                                    </li>
                                    <li>
                                        <a href="{{ route('register') }}" class="transition-colors hover:text-brand-500 dark:hover:text-brand-400">
                                            {{ __('mypolka.landing.primaryCta') }}
                                        </a>
                                    </li>
                                @endif
                            </ul>
                        </div>
                    </div>
                </div>

                <div class="mt-10 flex flex-col gap-2 border-t border-gray-100 pt-6 text-xs text-gray-400 sm:flex-row sm:items-center sm:justify-between dark:border-gray-800">
                    <p>&copy; {{ date('Y') }} {{ config('app.name', 'myPolka') }}. {{ __('mypolka.landing.footer.rights') }}</p>
                    <p>{{ __('mypolka.landing.footer.builtWith') }}</p>
                </div>
            </div>
        </footer>
    </div>
@endsection
