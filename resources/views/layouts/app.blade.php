<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr" class="h-full bg-gray-50 dark:bg-gray-900">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('layouts.favicons')

    @include('layouts.head-meta')
    @include('layouts.theme-init')

    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @include('layouts.accent-init')

    <!-- Theme Store -->
    <style>
        [x-cloak] {
            display: none !important;
        }
    </style>
    @php
        $cabinetStore = auth()->check()
            ? app(\App\Services\Stores\StoreContext::class)->current(auth()->user())
            : null;
        $cabinetMarketplaceKeys = array_keys(config('marketplaces', []));
        $cabinetStoreMarketplace = $cabinetStore?->marketplace;
        $cabinetMarketplaces = $cabinetStoreMarketplace && in_array($cabinetStoreMarketplace, $cabinetMarketplaceKeys, true)
            ? [$cabinetStoreMarketplace]
            : $cabinetMarketplaceKeys;
        $cabinetAllowAllMarketplaces = count($cabinetMarketplaces) > 1;

        $cabinetFilterConfig = [
            'marketplaces' => $cabinetMarketplaces,
            'periods' => \App\Support\Cabinet\CabinetPeriod::values(),
            'defaultMarketplace' => $cabinetAllowAllMarketplaces ? 'all' : ($cabinetMarketplaces[0] ?? 'all'),
            'allowAll' => $cabinetAllowAllMarketplaces,
            'defaultPeriod' => \App\Support\Cabinet\CabinetPeriod::DEFAULT_VALUE,
            'storageKey' => 'mypolka.cabinetFilter.'.(auth()->id() ?? 'guest'),
        ];
        $cabinetCounterConfig = [
            'enabled' => auth()->check(),
            'endpoint' => route('api.cabinet.counters'),
            'defer' => request()->routeIs('dashboard'),
        ];
        $subscriptionBanner = null;

        if (auth()->check()) {
            $subscriptionAccess = app(\App\Services\Subscriptions\ProductAccessService::class)
                ->forUser(auth()->user());

            if ($subscriptionAccess->expired) {
                $subscriptionBanner = [
                    'key' => 'expired',
                    'title' => __('mypolka.subscription.expired.title'),
                    'text' => __('mypolka.subscription.expired.text', [
                        'visible' => $subscriptionAccess->allowedCount(),
                        'total' => $subscriptionAccess->totalProducts,
                        'locked' => $subscriptionAccess->lockedCount(),
                    ]),
                    'action' => __('mypolka.subscription.expired.action'),
                ];
            } elseif ($subscriptionAccess->hasLocked()) {
                $subscriptionBanner = [
                    'key' => 'limit',
                    'title' => __('mypolka.subscription.limit.title'),
                    'text' => __('mypolka.subscription.limit.text', [
                        'visible' => $subscriptionAccess->allowedCount(),
                        'total' => $subscriptionAccess->totalProducts,
                        'locked' => $subscriptionAccess->lockedCount(),
                    ]),
                    'action' => __('mypolka.subscription.limit.action'),
                ];
            }
        }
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
                        (value) => this.marketplaceAllowed(value),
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

                marketplaceAllowed(value) {
                    return this.config.marketplaces.includes(value)
                        || ((this.config.allowAll ?? true) && value === 'all');
                },

                setMarketplace(value) {
                    const marketplace = this.marketplaceAllowed(value)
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

            Alpine.store('cabinetCounters', {
                config: @json($cabinetCounterConfig),
                reviews: null,
                alerts: null,
                loading: false,
                controller: null,

                init() {
                    if (! this.config.enabled) {
                        return;
                    }

                    const start = () => {
                        this.config.defer = false;
                        window.addEventListener('cabinet-filter-changed', () => this.refresh());
                        this.refresh();
                    };

                    if (this.config.defer) {
                        window.addEventListener('cabinet-overview-core-settled', start, { once: true });

                        return;
                    }

                    start();
                },

                async refresh() {
                    if (! this.config.enabled) {
                        return;
                    }

                    this.controller?.abort();
                    const controller = new AbortController();
                    this.controller = controller;
                    this.loading = true;
                    const query = Alpine.store('cabinetFilter').queryString();
                    const url = query ? `${this.config.endpoint}?${query}` : this.config.endpoint;

                    try {
                        const response = await fetch(url, {
                            credentials: 'same-origin',
                            signal: controller.signal,
                            headers: {
                                Accept: 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                        });

                        if (! response.ok) {
                            throw new Error('Counter request failed');
                        }

                        const payload = await response.json();

                        if (this.controller !== controller) {
                            return;
                        }

                        this.reviews = payload.data?.reviews ?? 0;
                        this.alerts = payload.data?.alerts ?? 0;
                    } catch (exception) {
                        if (exception?.name === 'AbortError') {
                            return;
                        }

                        this.reviews = this.reviews ?? 0;
                        this.alerts = this.alerts ?? 0;
                    } finally {
                        if (this.controller === controller) {
                            this.loading = false;
                        }
                    }
                },

                set(data) {
                    if (! data) {
                        return;
                    }

                    if (data.reviews !== undefined) {
                        this.reviews = data.reviews;
                    }

                    if (data.alerts !== undefined) {
                        this.alerts = data.alerts;
                    }

                    this.loading = false;
                },
            });
        });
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
                @if (session('admin_impersonation') && auth()->check())
                    <x-ui.alert variant="warning" class="mb-6 p-4">
                        <x-svg.alert-triangle class="size-5" />
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-warning-700 dark:text-warning-400">
                                {{ __('mypolka.admin.impersonation.bannerTitle', ['name' => auth()->user()->name]) }}
                            </p>
                            <p class="mt-0.5 text-sm text-warning-700 dark:text-warning-300">
                                {{ __('mypolka.admin.impersonation.bannerText') }}
                            </p>
                        </div>
                        <form method="POST" action="{{ route('admin.impersonation.stop') }}">
                            @csrf
                            <x-ui.button type="submit" variant="outline" size="sm">
                                {{ __('mypolka.admin.impersonation.stop') }}
                            </x-ui.button>
                        </form>
                    </x-ui.alert>
                @endif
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
                @if ($subscriptionBanner !== null)
                    <x-ui.alert variant="warning" class="mb-6 p-4">
                        <x-svg.alert-triangle class="size-5" />
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-warning-700 dark:text-warning-400">
                                {{ $subscriptionBanner['title'] }}
                            </p>
                            <p class="mt-0.5 text-sm text-warning-700 dark:text-warning-300">
                                {{ $subscriptionBanner['text'] }}
                            </p>
                        </div>
                        <x-ui.button as="a" :href="route('plans.index')" variant="outline" size="sm">
                            {{ $subscriptionBanner['action'] }}
                        </x-ui.button>
                    </x-ui.alert>
                @endif
                @yield('content')
            </div>
        </div>

    </div>

</body>

@stack('scripts')

</html>
