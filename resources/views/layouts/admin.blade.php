<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr" class="h-full bg-gray-50 dark:bg-gray-900">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    @include('layouts.favicons')
    @include('layouts.head-meta')
    @include('layouts.theme-init')

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @include('layouts.accent-init')

    <style>
        [x-cloak] {
            display: none !important;
        }
    </style>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.store('theme', {
                init() {
                    const savedTheme = localStorage.getItem('theme');
                    this.theme = savedTheme === 'dark' ? 'dark' : 'light';
                    this.updateTheme();
                },
                theme: 'light',
                resolvedTheme: 'light',
                set(value) {
                    value = value === 'dark' ? 'dark' : 'light';
                    this.theme = value;
                    localStorage.setItem('theme', value);
                    this.updateTheme();
                    window.dispatchEvent(new CustomEvent('theme-changed', { detail: value }));
                },
                toggle() {
                    this.set(this.resolvedTheme === 'dark' ? 'light' : 'dark');
                },
                updateTheme() {
                    const html = document.documentElement;
                    const isDark = this.theme === 'dark';
                    if (isDark) {
                        html.classList.add('dark');
                    } else {
                        html.classList.remove('dark');
                    }

                    this.resolvedTheme = isDark ? 'dark' : 'light';
                    html.setAttribute('data-color-scheme', this.resolvedTheme);
                    html.dataset['theme'] = this.resolvedTheme;
                    html.style.colorScheme = this.resolvedTheme;
                    if (document.body) {
                        document.body.dataset['theme'] = this.resolvedTheme;
                        document.body.style.colorScheme = this.resolvedTheme;
                    }
                }
            });
        });
    </script>
</head>

<body class="bg-gray-50 dark:bg-gray-900">
    @php
        $currentAdmin = auth('admin')->user();
    @endphp

    <div class="min-h-screen" x-data="{ sidebarOpen: false }">
        <div x-show="sidebarOpen" x-cloak x-on:click="sidebarOpen = false"
            class="fixed inset-0 z-40 bg-gray-900/50 xl:hidden" aria-hidden="true"></div>

        @include('layouts.admin-sidebar')

        <div class="min-w-0 xl:pl-64">
            @include('layouts.admin-header')

            <main class="mx-auto max-w-(--breakpoint-2xl) p-4 md:p-6">
                @if (session('status'))
                    <x-ui.alert variant="success" class="mb-6 p-4">
                        <x-svg.check-circle class="size-5" />
                        <x-ui.alert.description>{{ session('status') }}</x-ui.alert.description>
                    </x-ui.alert>
                @endif
                @if (session('error'))
                    <x-ui.alert variant="destructive" class="mb-6 p-4">
                        <x-svg.octagon-alert class="size-5" />
                        <x-ui.alert.description>{{ session('error') }}</x-ui.alert.description>
                    </x-ui.alert>
                @endif

                @yield('content')
            </main>
        </div>
    </div>
</body>

@stack('scripts')

</html>
