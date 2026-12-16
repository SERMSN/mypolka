<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr" class="h-full bg-gray-50 dark:bg-gray-900">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/svg+xml" href="{{ asset('assets/images/favicon/favicon.svg') }}">
    <link rel="apple-touch-icon" href="{{ asset('assets/images/favicon/apple-touch-icon.png') }}">

    @include('layouts.head-meta')

    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <!-- Theme Store -->
    <style>
        [x-cloak] {
            display: none !important;
        }
    </style>
    @php
        $cabinetFilterConfig = [
            'marketplaces' => array_keys(config('marketplaces', [])),
            'periods' => \App\Support\Cabinet\CabinetPeriod::values(),
            'defaultMarketplace' => 'all',
            'defaultPeriod' => \App\Support\Cabinet\CabinetPeriod::DEFAULT_VALUE,
            'storageKey' => 'mypolka.cabinetFilter.'.(auth()->id() ?? 'guest'),
        ];
    @endphp
    <!-- Theme Store -->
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

            Alpine.store('sidebar', {
                isExpanded: false,
                isMobileOpen: false,
                isHovered: false,

                init() {
                    const savedState = localStorage.getItem('sidebarExpanded');
                    if (window.innerWidth >= 1280) {
                        this.isExpanded = savedState === null ? true : savedState === 'true';
                    } else {
                        this.isExpanded = false;
                    }
                    this.isMobileOpen = false;

                    window.addEventListener('resize', () => {
                        this.handleResize();
                    });
                },

                handleResize() {
                    if (window.innerWidth < 1280) {
                        if (this.isMobileOpen) {
                             this.isMobileOpen = false;
                        }
                    } else {
                        this.isMobileOpen = false;
                        const savedState = localStorage.getItem('sidebarExpanded');
                        this.isExpanded = savedState === null ? true : savedState === 'true';
                    }
                },

                toggleExpanded() {
                    this.isExpanded = !this.isExpanded;
                    this.isMobileOpen = false;
                    
                    if (window.innerWidth >= 1280) {
                        localStorage.setItem('sidebarExpanded', this.isExpanded);
                    }
                },

                toggleMobileOpen() {
                    this.isMobileOpen = !this.isMobileOpen;
                },

                setMobileOpen(val) {
                    this.isMobileOpen = val;
                },

                setHovered(val) {
                    if (window.innerWidth >= 1280 && !this.isExpanded) {
                        this.isHovered = val;
                    }
                }
            });

            Alpine.store('cabinetFilter', {
                config: @json($cabinetFilterConfig),
                marketplace: 'all',
                period: 'month',

                init() {
                    const params = new URLSearchParams(window.location.search);
                    const stored = this.readStorage();
                    const marketplaceCandidates = [
                        params.get('marketplace'),
                        stored.marketplace,
                        this.config.defaultMarketplace,
                    ];
                    const periodCandidates = [
                        params.get('period'),
                        stored.period,
                        this.config.defaultPeriod,
                    ];

                    this.marketplace = marketplaceCandidates.find(
                        (value) => value === 'all' || this.config.marketplaces.includes(value),
                    ) ?? this.config.defaultMarketplace;
                    this.period = periodCandidates.find(
                        (value) => this.config.periods.includes(value),
                    ) ?? this.config.defaultPeriod;

                    this.persist();
                    this.syncUrl();
                },

                readStorage() {
                    try {
                        return JSON.parse(localStorage.getItem(this.config.storageKey) || '{}') || {};
                    } catch {
                        return {};
                    }
                },

                persist() {
                    try {
                        localStorage.setItem(
                            this.config.storageKey,
                            JSON.stringify({
                                marketplace: this.marketplace,
                                period: this.period,
                            }),
                        );
                    } catch {
                        // Storage can be unavailable in private browsing contexts.
                    }
                },

                setMarketplace(value) {
                    const marketplace = value === 'all' || this.config.marketplaces.includes(value)
                        ? value
                        : this.config.defaultMarketplace;

                    if (marketplace === this.marketplace) {
                        return;
                    }

                    this.marketplace = marketplace;
                    this.changed();
                },

                setPeriod(value) {
                    const period = this.config.periods.includes(value)
                        ? value
                        : this.config.defaultPeriod;

                    if (period === this.period) {
                        return;
                    }

                    this.period = period;
                    this.changed();
                },

                changed() {
                    this.persist();
                    this.syncUrl();

                    window.dispatchEvent(new CustomEvent('cabinet-filter-changed', {
                        detail: {
                            marketplace: this.marketplace,
                            period: this.period,
                        },
                    }));
                },

                applyTo(params) {
                    params.set('period', this.period);

                    if (this.marketplace !== 'all') {
                        params.set('marketplace', this.marketplace);
                    } else {
                        params.delete('marketplace');
                    }

                    return params;
                },

                queryParams() {
                    return this.applyTo(new URLSearchParams());
                },

                queryString() {
                    return this.queryParams().toString();
                },

                syncUrl() {
                    const params = this.applyTo(new URLSearchParams(window.location.search));
                    const query = params.toString();
                    const url = window.location.pathname + (query ? `?${query}` : '') + window.location.hash;

                    window.history.replaceState({}, '', url);
                },
            });
        });
    </script>

    <!-- Apply dark mode immediately to prevent flash -->
    <script>
        (function() {
            const savedTheme = localStorage.getItem('theme');
            const isDark = savedTheme === 'dark';
            if (isDark) {
                document.documentElement.classList.add('dark');
                document.documentElement.setAttribute('data-color-scheme', 'dark');
            } else {
                document.documentElement.classList.remove('dark');
                document.documentElement.setAttribute('data-color-scheme', 'light');
            }
        })();
    </script>
</head>

<body>



    <div class="min-h-screen xl:flex sidebar-expanded" x-data :class="{ 'sidebar-expanded': $store.sidebar.isExpanded || $store.sidebar.isHovered || $store.sidebar.isMobileOpen }">
        @include('layouts.backdrop')
        @include('layouts.sidebar')

        {{-- transition-all duration-300 ease-in-out --}}
        <div class="flex-1 min-w-0 ml-0 ltr:xl:ml-[90px] rtl:xl:ml-0 rtl:xl:mr-[90px] [.sidebar-expanded_&]:ltr:xl:ml-[290px] [.sidebar-expanded_&]:rtl:xl:ml-0 [.sidebar-expanded_&]:rtl:xl:mr-[290px] transition-all duration-300 ease-in-out">
            <!-- app header start -->
            @include('layouts.app-header')
            <!-- app header end -->
            <div class="p-4 mx-auto max-w-(--breakpoint-2xl) md:p-6">
                @if (session('status'))
                    <x-ui.alert variant="success" class="mb-6 p-4">
                        <x-svg.check-circle class="size-5" />
                        <x-ui.alert.description>{{ session('status') }}</x-ui.alert.description>
                    </x-ui.alert>
                @endif
                @yield('content')
            </div>
        </div>

    </div>

</body>

@stack('scripts')

</html>
