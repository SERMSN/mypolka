@extends('layouts.fullscreen-layout')

@php
    $isAuthenticated = auth()->check();
    $steps = ['create', 'explore', 'decide'];

    $marketplaceSeries = [1250000, 1120000, 850000];
    $marketplaceTotal = array_sum($marketplaceSeries);
    $marketplaces = collect(config('marketplaces'))
        ->map(fn ($marketplace, $key) => [
            'key' => $key,
            'label' => __($marketplace['label']),
            'dot' => $marketplace['dot_class'],
            'color' => $marketplace['color'],
        ])
        ->values()
        ->map(function ($marketplace, $index) use ($marketplaceSeries, $marketplaceTotal) {
            $marketplace['share'] = $marketplaceTotal > 0
                ? (int) round($marketplaceSeries[$index] / $marketplaceTotal * 100)
                : 0;

            return $marketplace;
        });

    $revenueValue = \App\Support\Format::currency(452960);
    $averageValue = \App\Support\Format::currency(8546);
    $revenueChange = \App\Support\Format::percent(12.8, 1, true);
    $averageChange = \App\Support\Format::percent(4.1, 1, true);

    $bentoOrders = [
        [
            'number' => 'MP-1-00381',
            'product' => __('mypolka.landing.bento.products.yogaMat'),
            'amount' => 2190,
            'items' => 1,
            'status' => 'delivered',
        ],
        [
            'number' => 'MP-1-00380',
            'product' => __('mypolka.landing.bento.products.backpack'),
            'amount' => 11970,
            'items' => 3,
            'status' => 'cancelled',
        ],
        [
            'number' => 'MP-1-00379',
            'product' => __('mypolka.landing.bento.products.mug'),
            'amount' => 790,
            'items' => 1,
            'status' => 'shipped',
        ],
    ];

    $iconButtonClass = 'rounded-full border border-gray-200/70 bg-white/70 text-gray-600 shadow-none backdrop-blur hover:bg-white dark:border-white/10 dark:bg-white/5 dark:text-gray-300 dark:hover:bg-white/10';
@endphp

@section('content')
    <div class="landing-aurora">
        <header class="site-header" x-data="{ open: false }">
            <div class="container">
                <div class="nav">
                    <x-brand.logo class="brand" />

                    <nav class="nav-links" aria-label="{{ __('mypolka.nav.primary') }}">
                        <a href="#features">{{ __('mypolka.nav.features') }}</a>
                        <a href="#preview">{{ __('mypolka.nav.dashboard') }}</a>
                        <a href="#how-it-works">{{ __('mypolka.nav.howItWorks') }}</a>
                    </nav>

                    <div class="nav-actions">
                        <div class="flex items-center gap-2">
                            <x-locale-switcher :trigger-class="$iconButtonClass" />

                            <x-ui.button variant="outline" size="icon" :class="$iconButtonClass"
                                aria-label="{{ __('mypolka.nav.theme') }}" @click="$store.theme.toggle()">
                                <x-svg.sun class="hidden size-5 dark:block" aria-hidden="true" />
                                <x-svg.moon class="size-5 dark:hidden" aria-hidden="true" />
                            </x-ui.button>
                        </div>

                        <div class="hidden items-center gap-4 md:flex">
                            @if ($isAuthenticated)
                                <a href="{{ route('profile.edit') }}" class="nav-login">
                                    {{ __('mypolka.nav.profile') }}
                                </a>
                                <a href="{{ route('dashboard') }}" class="btn btn-primary btn-small">
                                    {{ __('mypolka.nav.dashboard') }}
                                </a>
                            @else
                                <a href="{{ route('login') }}" class="nav-login">
                                    {{ __('mypolka.nav.signIn') }}
                                </a>
                                <a href="{{ route('register') }}" class="btn btn-primary btn-small">
                                    {{ __('mypolka.nav.signUp') }}
                                </a>
                            @endif
                        </div>

                        <x-ui.button variant="outline" size="icon" :class="$iconButtonClass . ' lg:hidden'"
                            x-on:click="open = !open" x-bind:aria-expanded="open ? 'true' : 'false'"
                            aria-controls="mobile-navigation" aria-label="{{ __('mypolka.nav.menu') }}">
                            <x-svg.menu x-show="!open" class="size-5" aria-hidden="true" />
                            <x-svg.x x-show="open" class="size-5" aria-hidden="true" />
                        </x-ui.button>
                    </div>
                </div>

                <div id="mobile-navigation" x-show="open" x-cloak class="mobile-menu lg:hidden">
                    <nav class="mobile-menu-links" aria-label="{{ __('mypolka.nav.primary') }}">
                        <a href="#features" x-on:click="open = false">{{ __('mypolka.nav.features') }}</a>
                        <a href="#preview" x-on:click="open = false">{{ __('mypolka.nav.dashboard') }}</a>
                        <a href="#how-it-works" x-on:click="open = false">{{ __('mypolka.nav.howItWorks') }}</a>
                    </nav>

                    <div class="mobile-menu-actions">
                        @if ($isAuthenticated)
                            <a href="{{ route('dashboard') }}" class="btn btn-primary">
                                {{ __('mypolka.nav.dashboard') }}
                            </a>
                            <a href="{{ route('profile.edit') }}" class="btn btn-ghost">
                                {{ __('mypolka.nav.profile') }}
                            </a>
                        @else
                            <a href="{{ route('register') }}" class="btn btn-primary">
                                {{ __('mypolka.nav.signUp') }}
                            </a>
                            <a href="{{ route('login') }}" class="btn btn-ghost">
                                {{ __('mypolka.nav.signIn') }}
                            </a>
                        @endif
                    </div>
                </div>
            </div>
        </header>

        <main>
            <section class="hero" id="preview" aria-labelledby="hero-title">
                <div class="container">
                    <div class="hero-grid">
                        <div class="hero-copy">
                            <span class="eyebrow">
                                <span class="eyebrow-dot"></span>
                                {{ __('mypolka.landing.badge') }}
                            </span>

                            <h1 id="hero-title">
                                {{ __('mypolka.landing.title') }}
                                <span class="headline-accent">{{ __('mypolka.landing.titleAccent') }}</span>
                            </h1>

                            <p class="lead">{{ __('mypolka.landing.subtitle') }}</p>

                            <div class="hero-actions">
                                @if ($isAuthenticated)
                                    <a href="{{ route('dashboard') }}" class="btn btn-primary">
                                        {{ __('mypolka.nav.dashboard') }}
                                        <x-svg.arrow-right aria-hidden="true" />
                                    </a>
                                    <a href="{{ route('profile.edit') }}" class="btn btn-ghost">
                                        {{ __('mypolka.nav.profile') }}
                                    </a>
                                @else
                                    <a href="{{ route('register') }}" class="btn btn-primary">
                                        {{ __('mypolka.landing.primaryCta') }}
                                        <x-svg.arrow-right aria-hidden="true" />
                                    </a>
                                @endif
                            </div>

                            <ul class="trust-list" aria-label="{{ __('mypolka.landing.trust.label') }}">
                                <li>
                                    <x-svg.check aria-hidden="true" />
                                    {{ __('mypolka.landing.trust.noCard') }}
                                </li>
                                <li>
                                    <x-svg.check aria-hidden="true" />
                                    {{ __('mypolka.landing.trust.marketplaces') }}
                                </li>
                                <li>
                                    <x-svg.check aria-hidden="true" />
                                    {{ __('mypolka.landing.trust.themes') }}
                                </li>
                            </ul>
                        </div>

                        <x-main.landing.hero-preview />
                    </div>
                </div>
            </section>

            <section class="market-strip" aria-label="{{ __('mypolka.landing.marketplaces.title') }}">
                <div class="container">
                    <div class="market-row">
                        <span class="market-label">{{ __('mypolka.landing.marketplaces.title') }}</span>

                        <div class="market-pills">
                            @foreach ($marketplaces as $marketplace)
                                <span class="market-pill">
                                    <span class="dot {{ $marketplace['dot'] }}"></span>
                                    {{ $marketplace['label'] }}
                                </span>
                            @endforeach
                        </div>

                        <span class="market-note">{{ __('mypolka.landing.marketplaces.note') }}</span>
                    </div>
                </div>
            </section>

            <section class="features" id="features">
                <div class="container">
                    <div class="section-head">
                        <span class="section-kicker">{{ __('mypolka.landing.features.eyebrow') }}</span>
                        <h2>{{ __('mypolka.landing.features.title') }}</h2>
                        <p>{{ __('mypolka.landing.features.subtitle') }}</p>
                    </div>

                    <div class="bento">
                        <article class="bento-card bento-wide">
                            <div class="card-head">
                                <h3 class="card-kicker">{{ __('mypolka.landing.preview.revenue') }}</h3>
                                <span class="card-link">
                                    {{ __('mypolka.landing.preview.period') }}
                                    <x-svg.arrow-right aria-hidden="true" />
                                </span>
                            </div>

                            <div class="card-value">{{ $revenueValue }}</div>
                            <div class="card-meta">
                                <b>{{ $revenueChange }}</b>
                                {{ __('mypolka.landing.bento.vsPrevious') }}
                            </div>

                            <div class="chart-wide">
                                <svg viewBox="0 0 600 170"
                                    aria-label="{{ __('mypolka.landing.preview.revenue') }} — {{ __('mypolka.landing.preview.period') }}"
                                    role="img">
                                    <defs>
                                        <linearGradient id="bentoArea" x1="0" y1="0" x2="0" y2="1">
                                            <stop offset="0" stop-color="#7485ff" stop-opacity=".32" />
                                            <stop offset="1" stop-color="#7485ff" stop-opacity="0" />
                                        </linearGradient>
                                        <linearGradient id="bentoLine" x1="0" y1="0" x2="1" y2="0">
                                            <stop offset="0" stop-color="#465fff" />
                                            <stop offset="1" stop-color="#1ed6ff" />
                                        </linearGradient>
                                    </defs>
                                    <g class="chart-grid">
                                        <path d="M0 28H600M0 70H600M0 112H600M0 154H600" />
                                    </g>
                                    <path
                                        d="M0 130C34 122 48 100 78 102C110 104 123 78 155 83C187 89 202 103 235 94C267 85 276 48 310 55C344 63 357 80 390 74C426 67 440 31 476 38C513 45 539 23 570 42C582 50 593 52 600 48V170H0Z"
                                        fill="url(#bentoArea)" />
                                    <path
                                        d="M0 130C34 122 48 100 78 102C110 104 123 78 155 83C187 89 202 103 235 94C267 85 276 48 310 55C344 63 357 80 390 74C426 67 440 31 476 38C513 45 539 23 570 42C582 50 593 52 600 48"
                                        fill="none" stroke="url(#bentoLine)" stroke-linecap="round"
                                        stroke-width="2.8" />
                                    <circle cx="310" cy="55" r="5" fill="#fff" stroke="#465fff" stroke-width="2.8" />
                                </svg>
                            </div>
                        </article>

                        <article class="bento-card">
                            <div class="card-head">
                                <h3 class="card-kicker">{{ __('mypolka.landing.bento.marketplaces') }}</h3>
                            </div>

                            <div class="bento-donut">
                                <div class="donut" aria-hidden="true">
                                    <div class="donut-label">
                                        <strong>{{ $marketplaces->count() }}</strong>
                                        <small>{{ __('mypolka.landing.preview.platformsUnit') }}</small>
                                    </div>
                                </div>

                                <ul class="donut-legend">
                                    @foreach ($marketplaces as $marketplace)
                                        <li>
                                            <span class="dot {{ $marketplace['dot'] }}"></span>
                                            {{ $marketplace['label'] }}
                                            <b>{{ $marketplace['share'] }}%</b>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        </article>

                        <article class="bento-card">
                            <div class="card-head">
                                <h3 class="card-kicker">{{ __('mypolka.landing.bento.orders') }}</h3>
                            </div>

                            <div class="order-list">
                                @foreach ($bentoOrders as $order)
                                    <div class="order-row">
                                        <span class="order-avatar">
                                            <x-svg.box aria-hidden="true" />
                                        </span>
                                        <span class="order-copy">
                                            <strong>{{ $order['number'] }} · {{ $order['product'] }}</strong>
                                            <small>{{ __('mypolka.statuses.' . $order['status']) }}</small>
                                        </span>
                                        <span class="order-amount">
                                            {{ \App\Support\Format::currency($order['amount']) }}
                                            <small>{{ trans_choice('mypolka.landing.bento.items', $order['items']) }}</small>
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        </article>

                        <article class="bento-card bento-wide">
                            <div class="card-head">
                                <h3 class="card-kicker">{{ __('mypolka.landing.preview.average') }}</h3>
                                <span class="card-link">
                                    {{ __('mypolka.landing.bento.quality') }}
                                    <x-svg.arrow-right aria-hidden="true" />
                                </span>
                            </div>

                            <div class="spark-wrap">
                                <div>
                                    <div class="card-value">{{ $averageValue }}</div>
                                    <div class="card-meta">
                                        <b>{{ $averageChange }}</b>
                                        {{ __('mypolka.landing.bento.vsPrevious') }}
                                    </div>
                                </div>

                                <div class="spark-chart" aria-hidden="true">
                                    <svg viewBox="0 0 240 68">
                                        <defs>
                                            <linearGradient id="bentoSpark" x1="0" y1="0" x2="1" y2="0">
                                                <stop offset="0" stop-color="#465fff" />
                                                <stop offset="1" stop-color="#1ed6ff" />
                                            </linearGradient>
                                        </defs>
                                        <path
                                            d="M0 55C16 50 24 38 38 41C54 45 60 28 76 31C93 34 103 45 120 36C136 27 143 20 160 24C177 28 189 15 207 18C220 20 229 12 240 6"
                                            fill="none" stroke="url(#bentoSpark)" stroke-linecap="round"
                                            stroke-width="2.4" />
                                    </svg>
                                </div>
                            </div>

                            <div class="market-share" aria-hidden="true">
                                <span class="share-wb"></span>
                                <span class="share-oz"></span>
                                <span class="share-ym"></span>
                            </div>

                            <div class="market-legend-mini">
                                @foreach ($marketplaces as $marketplace)
                                    <span>
                                        <span class="dot {{ $marketplace['dot'] }}"></span>
                                        {{ $marketplace['label'] }}
                                    </span>
                                @endforeach
                            </div>
                        </article>
                    </div>
                </div>
            </section>

            <section class="steps" id="how-it-works">
                <div class="container">
                    <div class="section-head">
                        <span class="section-kicker">{{ __('mypolka.landing.how.eyebrow') }}</span>
                        <h2>{{ __('mypolka.landing.how.title') }}</h2>
                    </div>

                    <div class="steps-grid">
                        @foreach ($steps as $step)
                            <article class="step-card">
                                <span class="step-index">{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                                <h3>{{ __('mypolka.landing.how.steps.' . $step . '.title') }}</h3>
                                <p>{{ __('mypolka.landing.how.steps.' . $step . '.text') }}</p>
                            </article>
                        @endforeach
                    </div>
                </div>
            </section>

            <section class="cta-section">
                <div class="container">
                    <div class="cta-panel">
                        <h2>{{ __('mypolka.landing.cta.title') }}</h2>
                        <p>{{ __('mypolka.landing.cta.subtitle') }}</p>

                        <div class="cta-actions">
                            @if ($isAuthenticated)
                                <a href="{{ route('dashboard') }}" class="btn btn-light">
                                    {{ __('mypolka.nav.dashboard') }}
                                    <x-svg.arrow-right aria-hidden="true" />
                                </a>
                                <a href="{{ route('profile.edit') }}" class="btn btn-outline-light">
                                    {{ __('mypolka.nav.profile') }}
                                </a>
                            @else
                                <a href="{{ route('register') }}" class="btn btn-light">
                                    {{ __('mypolka.landing.cta.button') }}
                                    <x-svg.arrow-right aria-hidden="true" />
                                </a>
                                <a href="{{ route('login') }}" class="btn btn-outline-light">
                                    {{ __('mypolka.nav.signIn') }}
                                </a>
                            @endif
                        </div>

                        <div class="cta-note">{{ __('mypolka.landing.cta.note') }}</div>
                    </div>
                </div>
            </section>
        </main>

        <footer class="site-footer">
            <div class="container">
                <div class="footer-inner">
                    <div class="footer-brand">
                        <x-brand.logo class="brand" />
                        <span>{{ __('mypolka.landing.footer.tagline') }}</span>
                    </div>

                    <nav class="footer-links" aria-label="{{ __('mypolka.nav.primary') }}">
                        <a href="#features">{{ __('mypolka.nav.features') }}</a>
                        <a href="#how-it-works">{{ __('mypolka.nav.howItWorks') }}</a>

                        @if ($isAuthenticated)
                            <a href="{{ route('dashboard') }}">{{ __('mypolka.nav.dashboard') }}</a>
                            <a href="{{ route('profile.edit') }}">{{ __('mypolka.nav.profile') }}</a>
                        @else
                            <a href="{{ route('login') }}">{{ __('mypolka.nav.signIn') }}</a>
                            <a href="{{ route('register') }}">{{ __('mypolka.nav.signUp') }}</a>
                        @endif
                    </nav>

                    <span>&copy; {{ date('Y') }} myPolka</span>
                </div>
            </div>
        </footer>
    </div>
@endsection
