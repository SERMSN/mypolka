@extends('layouts.fullscreen-layout')

@php
    $isAuthenticated = auth()->check();
    $publicPlans = \App\Models\SubscriptionPlan::query()
        ->where('is_public', true)
        ->where('is_active', true)
        ->orderBy('sort_order')
        ->get();
    $annualDiscount = max(0, (int) config('subscription.annual_discount_percent', 10));
    $trialDays = max(1, (int) config('subscription.trial_days', 14));
    $steps = ['create', 'explore', 'decide'];
    $locales = config('app.available_locales', ['en']);
    $accentOptions = ['brand', 'green', 'blue', 'purple', 'red'];

    $marketplaces = collect(config('marketplaces'))
        ->map(fn ($marketplace, $key) => [
            'key' => $key,
            'label' => __($marketplace['label']),
            'dot' => $marketplace['dot_class'],
        ])
        ->values();

    $revenueValue = \App\Support\Format::currency(452960);
    $revenueChange = \App\Support\Format::percent(12.8, 1, true);
    $reportDate = now()->locale(app()->getLocale())->translatedFormat('F Y');
    $chartLabels = (array) __('mypolka.landing.index.chart.axis');
    $salesRingValue = \App\Support\Format::percent(61, 0);
    $drrValue = \App\Support\Format::percent(23.4, 1);
    $growthSpend = \App\Support\Format::currency(84784);
    $campaignSearchSpend = \App\Support\Format::currency(47650);
    $campaignOrderSpend = \App\Support\Format::currency(16810);

    $catalogItems = [
        ['icon' => 'receipt', 'key' => 'orders'],
        ['icon' => 'box', 'key' => 'products'],
        ['icon' => 'tag', 'key' => 'prices'],
        ['icon' => 'layers', 'key' => 'stocks'],
        ['icon' => 'wallet', 'key' => 'finance'],
        ['icon' => 'unit-economics', 'key' => 'unit_economics'],
        ['icon' => 'megaphone', 'key' => 'advertising'],
        ['icon' => 'star', 'key' => 'reviews'],
        ['icon' => 'product-cards', 'key' => 'product_cards'],
        ['icon' => 'bell', 'key' => 'alerts'],
        ['icon' => 'database', 'key' => 'sync'],
        ['icon' => 'stores', 'key' => 'stores'],
        ['icon' => 'reports', 'key' => 'reports'],
        ['icon' => 'bar-chart', 'key' => 'channels'],
    ];
@endphp

@section('content')
    <script>
        (function () {
            document.documentElement.classList.add('js');
        })();
    </script>

    <div class="landing-index" x-data="{ open: false }">
        <div class="scroll-progress" data-scroll-progress aria-hidden="true"></div>

        <header class="topbar">
            <div class="container topbar__inner">
                <a href="{{ route('home') }}" class="brand-wordmark" aria-label="{{ config('app.name', 'myPolka') }}">
                    <x-brand.wordmark />
                </a>

                <nav class="topbar__nav" aria-label="{{ __('mypolka.nav.primary') }}">
                    <a href="#features" class="is-active">{{ __('mypolka.nav.features') }}</a>
                    <a href="#chapter-summary">{{ __('mypolka.nav.dashboard') }}</a>
                    <a href="#how-it-works">{{ __('mypolka.nav.howItWorks') }}</a>
                    <a href="#pricing">{{ __('mypolka.nav.pricing') }}</a>
                </nav>

                <div class="topbar__actions">
                    <div class="locale-switch" role="group" aria-label="{{ __('mypolka.locales.switch') }}">
                        @foreach ($locales as $locale)
                            <a href="{{ route('locale.switch', ['locale' => $locale]) }}"
                                class="locale-switch__link {{ app()->getLocale() === $locale ? 'is-active' : '' }}"
                                hreflang="{{ $locale }}"
                                @if (app()->getLocale() === $locale) aria-current="true" @endif>
                                {{ strtoupper($locale) }}
                            </a>
                        @endforeach
                    </div>

                    <button type="button" class="icon-btn theme-toggle" aria-label="{{ __('mypolka.nav.theme') }}"
                        x-on:click="$store.theme.toggle()">
                        <x-svg.sun class="theme-icon theme-icon--sun" aria-hidden="true" />
                        <x-svg.moon class="theme-icon theme-icon--moon" aria-hidden="true" />
                    </button>

                    <div class="accent-picker" data-accent-picker>
                        <button type="button" class="icon-btn accent-picker__btn" data-accent-toggle
                            data-accent-prefix="{{ __('mypolka.landing.appearance.accent.trigger') }}"
                            aria-haspopup="menu" aria-expanded="false" aria-controls="accent-menu"
                            aria-label="{{ __('mypolka.landing.appearance.accent.trigger') }}: {{ __('mypolka.landing.appearance.accent.options.brand.label') }}"
                            title="{{ __('mypolka.landing.appearance.accent.trigger') }}: {{ __('mypolka.landing.appearance.accent.options.brand.label') }}">
                            <span class="accent-picker__orb" aria-hidden="true"></span>
                        </button>

                        <div class="accent-picker__menu" id="accent-menu" data-accent-menu role="menu"
                            aria-hidden="true" hidden>
                            <p class="accent-picker__title">{{ __('mypolka.landing.appearance.accent.title') }}</p>
                            <p class="accent-picker__hint">{{ __('mypolka.landing.appearance.accent.hint') }}</p>

                            <div class="accent-picker__list">
                                @foreach ($accentOptions as $accent)
                                    <button type="button" class="accent-option {{ $accent === 'brand' ? 'is-active' : '' }}"
                                        role="menuitemradio" aria-checked="{{ $accent === 'brand' ? 'true' : 'false' }}"
                                        data-accent-option="{{ $accent }}"
                                        data-accent-label="{{ __('mypolka.landing.appearance.accent.options.' . $accent . '.label') }}">
                                        <span class="accent-option__swatch swatch--{{ $accent }}" aria-hidden="true"></span>
                                        <span class="accent-option__copy">
                                            <span class="accent-option__name">{{ __('mypolka.landing.appearance.accent.options.' . $accent . '.label') }}</span>
                                            <span class="accent-option__hint">{{ __('mypolka.landing.appearance.accent.options.' . $accent . '.hint') }}</span>
                                        </span>
                                        <span class="accent-option__check" aria-hidden="true">
                                            <x-svg.check />
                                        </span>
                                    </button>
                                @endforeach
                            </div>

                            <p class="accent-picker__foot">
                                <span class="accent-picker__dots" aria-hidden="true"><i></i><i></i><i></i></span>
                                {{ __('mypolka.landing.appearance.accent.saved') }}
                            </p>
                        </div>
                    </div>

                    @if ($isAuthenticated)
                        <a href="{{ route('profile.edit') }}" class="btn btn--text btn--small topbar__login">{{ __('mypolka.nav.profile') }}</a>
                        <a href="{{ route('dashboard') }}" class="btn btn--filled btn--small topbar__cta">{{ __('mypolka.nav.dashboard') }}</a>
                    @else
                        <a href="{{ route('login') }}" class="btn btn--text btn--small topbar__login">{{ __('mypolka.nav.signIn') }}</a>
                        <a href="{{ route('register') }}" class="btn btn--filled btn--small topbar__cta">{{ __('mypolka.nav.signUp') }}</a>
                    @endif

                    <button type="button" class="icon-btn topbar__menu" x-on:click="open = !open"
                        x-bind:aria-expanded="open ? 'true' : 'false'" aria-controls="mobile-navigation"
                        aria-label="{{ __('mypolka.nav.menu') }}">
                        <x-svg.menu x-show="!open" aria-hidden="true" />
                        <x-svg.x x-show="open" x-cloak aria-hidden="true" />
                    </button>
                </div>
            </div>

            <div class="container mobile-nav" id="mobile-navigation" x-show="open" x-cloak>
                <nav class="mobile-nav__links" aria-label="{{ __('mypolka.nav.primary') }}">
                    <a href="#features" x-on:click="open = false">{{ __('mypolka.nav.features') }}</a>
                    <a href="#chapter-summary" x-on:click="open = false">{{ __('mypolka.nav.dashboard') }}</a>
                    <a href="#how-it-works" x-on:click="open = false">{{ __('mypolka.nav.howItWorks') }}</a>
                    <a href="#pricing" x-on:click="open = false">{{ __('mypolka.nav.pricing') }}</a>
                </nav>
                <div class="mobile-nav__actions">
                    @if ($isAuthenticated)
                        <a href="{{ route('dashboard') }}" class="btn btn--filled">{{ __('mypolka.nav.dashboard') }}</a>
                        <a href="{{ route('profile.edit') }}" class="btn btn--outlined">{{ __('mypolka.nav.profile') }}</a>
                    @else
                        <a href="{{ route('register') }}" class="btn btn--filled">{{ __('mypolka.nav.signUp') }}</a>
                        <a href="{{ route('login') }}" class="btn btn--outlined">{{ __('mypolka.nav.signIn') }}</a>
                    @endif
                </div>
            </div>
        </header>

        <main>
            <section class="index-hero" id="preview" aria-labelledby="hero-title">
                <div class="container index-hero__grid">
                    <div class="index-hero__copy" data-reveal>
                        <a href="{{ route('home') }}" class="index-hero__brand brand-wordmark" aria-label="{{ config('app.name', 'myPolka') }}">
                            <x-brand.wordmark />
                        </a>

                        <span class="eyebrow">{{ __('mypolka.landing.badge') }}</span>
                        <h1 id="hero-title">
                            {{ __('mypolka.landing.title') }}<br>
                            <span class="text-primary">{{ __('mypolka.landing.titleAccent') }}</span>
                        </h1>
                        <p class="index-hero__lead">{{ __('mypolka.landing.subtitle') }}</p>

                        <div class="index-hero__actions">
                            @if ($isAuthenticated)
                                <a href="{{ route('dashboard') }}" class="btn btn--filled">
                                    {{ __('mypolka.nav.dashboard') }}
                                    <x-svg.arrow-right aria-hidden="true" />
                                </a>
                                <a href="{{ route('profile.edit') }}" class="btn btn--outlined">{{ __('mypolka.nav.profile') }}</a>
                            @else
                                <a href="{{ route('register') }}" class="btn btn--filled">
                                    {{ __('mypolka.landing.primaryCta') }}
                                    <x-svg.arrow-right aria-hidden="true" />
                                </a>
                                <a href="#features" class="btn btn--outlined">{{ __('mypolka.nav.features') }}</a>
                            @endif
                        </div>

                        <ul class="index-hero__trust" aria-label="{{ __('mypolka.landing.trust.label') }}">
                            <li class="chip chip--trust"><x-svg.check-circle aria-hidden="true" />{{ __('mypolka.landing.trust.noCard') }}</li>
                            <li class="chip chip--trust"><x-svg.check-circle aria-hidden="true" />{{ __('mypolka.landing.trust.marketplaces') }}</li>
                            <li class="chip chip--trust"><x-svg.check-circle aria-hidden="true" />{{ __('mypolka.landing.trust.themes') }}</li>
                        </ul>
                    </div>

                    <aside class="index-report" data-reveal style="--delay: 120ms" aria-label="{{ __('mypolka.landing.index.report.title') }}">
                        <div class="index-report__top">
                            <div>
                                <span class="index-report__kicker">{{ __('mypolka.landing.index.report.kicker', ['date' => $reportDate]) }}</span>
                                <h3>{{ __('mypolka.landing.index.report.title') }}</h3>
                            </div>
                            <span class="index-report__stamp">01</span>
                        </div>

                        <div class="index-report__metric">
                            <span class="mini-label">{{ __('mypolka.landing.index.report.revenueLabel') }}</span>
                            <div class="mini-value" data-count="452960" data-format="currency">{{ $revenueValue }}</div>
                            <span class="trend trend--up">
                                <x-svg.trending-up aria-hidden="true" />
                                {{ __('mypolka.landing.index.report.trend', ['change' => $revenueChange]) }}
                            </span>
                        </div>

                        <div class="index-report__chart">
                            <svg viewBox="0 0 600 210" role="img"
                                aria-label="{{ __('mypolka.landing.index.report.chartAlt') }}">
                                <g>
                                    <line class="grid-line" x1="0" y1="30" x2="600" y2="30" />
                                    <line class="grid-line" x1="0" y1="81" x2="600" y2="81" />
                                    <line class="grid-line" x1="0" y1="132" x2="600" y2="132" />
                                    <line class="grid-line" x1="0" y1="183" x2="600" y2="183" />
                                </g>
                                <g class="chart-label" aria-hidden="true">
                                    @foreach ($chartLabels as $label)
                                        <text x="0" y="{{ 23 + $loop->index * 51 }}">{{ $label }}</text>
                                    @endforeach
                                </g>
                                <path class="chart-area" d="M0 149 C37 140 51 117 80 122 C111 127 124 99 156 104 C189 109 204 132 236 121 C268 110 281 69 312 76 C344 83 359 104 390 97 C425 89 442 50 476 58 C513 66 540 44 570 62 C582 70 593 73 600 69 V188 H0Z" />
                                <path class="chart-line" pathLength="1" d="M0 149 C37 140 51 117 80 122 C111 127 124 99 156 104 C189 109 204 132 236 121 C268 110 281 69 312 76 C344 83 359 104 390 97 C425 89 442 50 476 58 C513 66 540 44 570 62 C582 70 593 73 600 69" />
                                <path class="chart-line" pathLength="1" d="M0 119 C38 113 56 107 80 110 C108 114 126 100 156 104 C182 108 206 115 236 109 C262 103 282 87 312 91 C340 95 360 104 390 100 C418 96 448 80 476 83 C503 86 541 73 570 80 C584 83 594 86 600 83" style="opacity:.45" />
                                <circle class="chart-dot" cx="476" cy="58" r="4.5" />
                                <circle class="chart-dot" cx="570" cy="62" r="4.5" />
                            </svg>
                        </div>

                        <div class="index-report__foot">
                            <div class="index-report__channels">
                                @foreach ($marketplaces as $marketplace)
                                    <span class="chip">
                                        <span class="market-dot {{ $marketplace['dot'] }}" aria-hidden="true"></span>
                                        {{ $marketplace['label'] }}
                                    </span>
                                @endforeach
                            </div>
                            <span class="status-chip">{{ __('mypolka.landing.index.report.sync') }}</span>
                        </div>
                    </aside>
                </div>
            </section>

            <section class="section index-chapters" id="features">
                <div class="container">
                    <div class="section-heading" data-reveal>
                        <span class="eyebrow">{{ __('mypolka.landing.index.chapters.eyebrow') }}</span>
                        <h2>{{ __('mypolka.landing.index.chapters.title') }}</h2>
                        <p>{{ __('mypolka.landing.index.chapters.subtitle') }}</p>
                    </div>

                    <div class="index-layout">
                        <aside class="index-rail" aria-label="{{ __('mypolka.landing.index.chapters.rail.label') }}">
                            <span class="index-rail__label">{{ __('mypolka.landing.index.chapters.rail.label') }}</span>
                            <nav class="index-rail__links">
                                <a class="index-rail__link is-active" href="#chapter-summary" data-chapter-link aria-current="true"><span>01</span><span>{{ __('mypolka.landing.index.chapters.rail.summary') }}</span></a>
                                <a class="index-rail__link" href="#chapter-money" data-chapter-link><span>02</span><span>{{ __('mypolka.landing.index.chapters.rail.money') }}</span></a>
                                <a class="index-rail__link" href="#chapter-catalog" data-chapter-link><span>03</span><span>{{ __('mypolka.landing.index.chapters.rail.catalog') }}</span></a>
                                <a class="index-rail__link" href="#chapter-growth" data-chapter-link><span>04</span><span>{{ __('mypolka.landing.index.chapters.rail.growth') }}</span></a>
                            </nav>
                            <div class="index-rail__foot">
                                <span class="index-rail__dot" aria-hidden="true"></span>
                                {{ __('mypolka.landing.index.chapters.rail.sync') }}
                            </div>
                        </aside>

                        <div class="index-chapter-list">
                            <article class="index-chapter" id="chapter-summary" data-reveal>
                                <div class="index-chapter__copy">
                                    <span class="index-chapter__number">01</span>
                                    <h3>{{ __('mypolka.landing.index.chapters.summary.title') }}</h3>
                                    <p>{{ __('mypolka.landing.index.chapters.summary.text') }}</p>
                                    <div class="index-chapter__points">
                                        @foreach (__('mypolka.landing.index.chapters.summary.points') as $point)
                                            <div class="index-chapter__point"><x-svg.check-circle aria-hidden="true" /><span>{{ $point }}</span></div>
                                        @endforeach
                                    </div>
                                </div>
                                <div class="index-chapter__visual">
                                    <div class="browser-frame">
                                        <div class="browser-frame__bar"><span class="browser-frame__dots" aria-hidden="true"><span></span><span></span><span></span></span><span class="browser-frame__url">mypolka.test/orders</span></div>
                                        <img class="index-chapter__image index-chapter__image--light" src="{{ asset('assets/images/landing/orders-light.png') }}" alt="{{ __('mypolka.landing.index.chapters.summary.imageAlt') }}" loading="lazy" decoding="async">
                                        <img class="index-chapter__image index-chapter__image--dark" src="{{ asset('assets/images/landing/orders-dark.png') }}" alt="{{ __('mypolka.landing.index.chapters.summary.imageAlt') }}" loading="lazy" decoding="async">
                                    </div>
                                    <div class="index-float index-float--top">
                                        <x-svg.receipt aria-hidden="true" />
                                        <span><strong data-count="61">61</strong><small>{{ __('mypolka.landing.index.chapters.summary.floatLabel') }}</small></span>
                                    </div>
                                </div>
                            </article>

                            <article class="index-chapter index-chapter--reverse" id="chapter-money" data-reveal>
                                <div class="index-chapter__copy">
                                    <span class="index-chapter__number">02</span>
                                    <h3>{{ __('mypolka.landing.index.chapters.money.title') }}</h3>
                                    <p>{{ __('mypolka.landing.index.chapters.money.text') }}</p>
                                    <div class="index-chapter__points">
                                        @foreach (__('mypolka.landing.index.chapters.money.points') as $point)
                                            <div class="index-chapter__point"><x-svg.check-circle aria-hidden="true" /><span>{{ $point }}</span></div>
                                        @endforeach
                                    </div>
                                </div>
                                <div class="index-chapter__visual">
                                    <div class="browser-frame">
                                        <div class="browser-frame__bar"><span class="browser-frame__dots" aria-hidden="true"><span></span><span></span><span></span></span><span class="browser-frame__url">mypolka.test/finance</span></div>
                                        <img class="index-chapter__image index-chapter__image--light" src="{{ asset('assets/images/landing/finance-light.png') }}" alt="{{ __('mypolka.landing.index.chapters.money.imageAlt') }}" loading="lazy" decoding="async">
                                        <img class="index-chapter__image index-chapter__image--dark" src="{{ asset('assets/images/landing/finance-dark.png') }}" alt="{{ __('mypolka.landing.index.chapters.money.imageAlt') }}" loading="lazy" decoding="async">
                                    </div>
                                    <div class="index-float index-float--ring">
                                        <div class="chart-ring donut" style="--ring-size: 62px; --ring-offset: 39">
                                            <svg viewBox="0 0 100 100" aria-hidden="true">
                                                <circle class="ring__track" cx="50" cy="50" r="42" pathLength="100" />
                                                <circle class="ring__value" cx="50" cy="50" r="42" pathLength="100" />
                                            </svg>
                                            <span class="ring__label">{{ $salesRingValue }}</span>
                                        </div>
                                        <span><strong>{{ __('mypolka.landing.index.chapters.money.floatTitle') }}</strong><small>{{ __('mypolka.landing.index.chapters.money.floatLabel') }}</small></span>
                                    </div>
                                </div>
                            </article>

                            <article class="index-chapter" id="chapter-catalog" data-reveal>
                                <div class="index-chapter__copy">
                                    <span class="index-chapter__number">03</span>
                                    <h3>{{ __('mypolka.landing.index.chapters.catalog.title') }}</h3>
                                    <p>{{ __('mypolka.landing.index.chapters.catalog.text') }}</p>
                                    <div class="index-chapter__points">
                                        @foreach (__('mypolka.landing.index.chapters.catalog.points') as $point)
                                            <div class="index-chapter__point"><x-svg.check-circle aria-hidden="true" /><span>{{ $point }}</span></div>
                                        @endforeach
                                    </div>
                                </div>
                                <div class="index-chapter__visual">
                                    <div class="browser-frame">
                                        <div class="browser-frame__bar"><span class="browser-frame__dots" aria-hidden="true"><span></span><span></span><span></span></span><span class="browser-frame__url">mypolka.test/products</span></div>
                                        <img class="index-chapter__image index-chapter__image--light" src="{{ asset('assets/images/landing/products-light.png') }}" alt="{{ __('mypolka.landing.index.chapters.catalog.imageAlt') }}" loading="lazy" decoding="async">
                                        <img class="index-chapter__image index-chapter__image--dark" src="{{ asset('assets/images/landing/products-dark.png') }}" alt="{{ __('mypolka.landing.index.chapters.catalog.imageAlt') }}" loading="lazy" decoding="async">
                                    </div>
                                    <div class="index-float index-float--bottom">
                                        <x-svg.layers aria-hidden="true" />
                                        <span><strong data-count="30">30</strong><small>{{ __('mypolka.landing.index.chapters.catalog.floatLabel') }}</small></span>
                                    </div>
                                </div>
                            </article>

                            <article class="index-chapter index-chapter--reverse" id="chapter-growth" data-reveal>
                                <div class="index-chapter__copy">
                                    <span class="index-chapter__number">04</span>
                                    <h3>{{ __('mypolka.landing.index.chapters.growth.title') }}</h3>
                                    <p>{{ __('mypolka.landing.index.chapters.growth.text') }}</p>
                                    <div class="index-chapter__points">
                                        @foreach (__('mypolka.landing.index.chapters.growth.points') as $point)
                                            <div class="index-chapter__point"><x-svg.check-circle aria-hidden="true" /><span>{{ $point }}</span></div>
                                        @endforeach
                                    </div>
                                </div>
                                <div class="index-chapter__visual">
                                    <div class="index-growth">
                                        <div class="index-growth__grid">
                                            <div class="index-growth__ring">
                                                <div class="chart-ring" style="--ring-size: 122px; --ring-offset: 76.6">
                                                    <svg viewBox="0 0 100 100" aria-hidden="true">
                                                        <circle class="ring__track" cx="50" cy="50" r="42" pathLength="100" />
                                                        <circle class="ring__value" cx="50" cy="50" r="42" pathLength="100" />
                                                    </svg>
                                                    <span class="ring__label">{{ $drrValue }}<small>{{ __('mypolka.landing.index.chapters.growth.ringLabel') }}</small></span>
                                                </div>
                                                <p>{{ __('mypolka.landing.index.chapters.growth.ringNote', ['amount' => $growthSpend]) }}</p>
                                            </div>
                                            <div class="index-growth__right">
                                                <div class="progress-list">
                                                    <div class="progress-row">
                                                        <div class="progress-row__top"><span>{{ __('mypolka.landing.index.chapters.growth.campaignSearch') }}</span><b>{{ $campaignSearchSpend }}</b></div>
                                                        <div class="hbar"><div class="hbar__fill" style="--w: 78%; --delay: 100ms"></div></div>
                                                    </div>
                                                    <div class="progress-row">
                                                        <div class="progress-row__top"><span>{{ __('mypolka.landing.index.chapters.growth.campaignOrder') }}</span><b>{{ $campaignOrderSpend }}</b></div>
                                                        <div class="hbar"><div class="hbar__fill" style="--w: 46%; --bar-color: var(--accent-2); --delay: 180ms"></div></div>
                                                    </div>
                                                </div>
                                                <div class="sync-list">
                                                    <div class="sync-row"><span class="sync-row__dot sync-row__dot--done"></span><span class="sync-row__copy">{{ __('mypolka.landing.index.chapters.growth.syncCatalog') }}</span><span class="sync-row__time">{{ trans_choice('mypolka.landing.index.chapters.growth.productsCount', 10) }}</span></div>
                                                    <div class="sync-row"><span class="sync-row__dot sync-row__dot--done"></span><span class="sync-row__copy">{{ __('mypolka.landing.index.chapters.growth.syncOrders') }}</span><span class="sync-row__time">277 / 25</span></div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </article>
                        </div>
                    </div>
                </div>
            </section>

            <section class="section section--compact index-catalog">
                <div class="container">
                    <div class="section-heading" data-reveal>
                        <span class="eyebrow">{{ __('mypolka.landing.index.catalog.eyebrow') }}</span>
                        <h2>{{ __('mypolka.landing.index.catalog.title') }}</h2>
                        <p>{{ __('mypolka.landing.index.catalog.subtitle') }}</p>
                    </div>

                    <div class="index-catalog__grid">
                        @foreach ($catalogItems as $item)
                            <div class="index-catalog__item" data-reveal>
                                <x-dynamic-component :component="'svg.' . $item['icon']" class="index-catalog__icon" aria-hidden="true" />
                                <div>
                                    <h4>{{ __('mypolka.landing.index.catalog.items.' . $item['key'] . '.title') }}</h4>
                                    <p>{{ __('mypolka.landing.index.catalog.items.' . $item['key'] . '.text') }}</p>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>

            <section class="section index-steps" id="how-it-works">
                <div class="container">
                    <div class="section-heading" data-reveal>
                        <span class="eyebrow">{{ __('mypolka.landing.how.eyebrow') }}</span>
                        <h2>{{ __('mypolka.landing.how.title') }}</h2>
                    </div>

                    <div class="steps-grid">
                        @foreach ($steps as $step)
                            <article class="step-card" data-reveal style="--delay: {{ $loop->index * 100 }}ms">
                                <span class="step-index">{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                                <h3>{{ __('mypolka.landing.how.steps.' . $step . '.title') }}</h3>
                                <p>{{ __('mypolka.landing.how.steps.' . $step . '.text') }}</p>
                            </article>
                        @endforeach
                    </div>
                </div>
            </section>

            <section class="section section--compact" id="pricing">
                @if ($publicPlans->isNotEmpty())
                    <div class="container" x-data="{ annual: false }">
                        <div class="section-heading" data-reveal>
                            <span class="eyebrow">{{ __('mypolka.landing.pricing.eyebrow') }}</span>
                            <h2>{{ __('mypolka.landing.pricing.title') }}</h2>
                            <p>{{ __('mypolka.landing.pricing.subtitle') }}</p>
                        </div>
                        <div class="pricing-head" data-reveal>
                            <p class="pricing-trial">
                                {{ __('mypolka.landing.pricing.trial', ['days' => $trialDays]) }}
                            </p>
                            <div class="billing-toggle" role="group">
                                <button type="button" class="billing-toggle__option"
                                    x-bind:class="{ 'is-active': ! annual }" x-on:click="annual = false">
                                    {{ __('mypolka.subscription.billing.monthly') }}
                                </button>
                                <button type="button" class="billing-toggle__option"
                                    x-bind:class="{ 'is-active': annual }" x-on:click="annual = true">
                                    {{ __('mypolka.subscription.billing.annual') }}
                                    @if ($annualDiscount > 0)
                                        <span class="billing-toggle__save">−{{ $annualDiscount }}%</span>
                                    @endif
                                </button>
                            </div>
                        </div>
                        <div class="pricing-grid">
                            @foreach ($publicPlans as $plan)
                                @php
                                    $annualPrice = $plan->annualPrice($annualDiscount);
                                    $originalAnnualPrice = round((float) $plan->price_monthly * 12, 2);
                                @endphp
                                <article class="pricing-card pricing-card--{{ $plan->code }}" data-reveal style="--delay: {{ $loop->index * 100 }}ms">
                                    <div class="pricing-card__head">
                                        <h3>{{ $plan->localizedName() }}</h3>
                                        @if ($plan->code === 'standard')
                                            <span class="pricing-card__badge">{{ __('mypolka.subscription.popular') }}</span>
                                        @endif
                                    </div>
                                    @if ($plan->localizedDescription())
                                        <p class="pricing-card__description">{{ $plan->localizedDescription() }}</p>
                                    @endif
                                    <div class="pricing-card__prices">
                                        <div class="pricing-price" x-show="! annual">
                                            <span class="pricing-price__amount">{{ \App\Support\Format::currency($plan->price_monthly) }}</span>
                                            <span class="pricing-price__period">{{ __('mypolka.subscription.perMonth') }}</span>
                                        </div>
                                        <p class="pricing-price__equivalent" x-show="! annual">
                                            {{ __('mypolka.subscription.billing.monthlyHint') }}
                                        </p>
                                        <div x-show="annual" x-cloak>
                                            <div class="pricing-price pricing-price--old">
                                                <span class="pricing-price__old price-old-slash">{{ \App\Support\Format::currency($originalAnnualPrice) }}</span>
                                                @if ($annualDiscount > 0)
                                                    <span class="pricing-price__badge">{{ __('mypolka.subscription.yearDiscount', ['discount' => $annualDiscount]) }}</span>
                                                @endif
                                            </div>
                                            <div class="pricing-price">
                                                <span class="pricing-price__amount">{{ \App\Support\Format::currency($annualPrice) }}</span>
                                                <span class="pricing-price__period">{{ __('mypolka.subscription.perYear') }}</span>
                                            </div>
                                            <p class="pricing-price__equivalent">
                                                ≈ {{ \App\Support\Format::currency(round($annualPrice / 12, 2)) }} {{ __('mypolka.subscription.perMonth') }}
                                            </p>
                                        </div>
                                    </div>
                                    <p class="pricing-card__limits">
                                        {{ __('mypolka.subscription.card.limits', [
                                            'stores' => \App\Support\Format::number($plan->max_stores),
                                            'marketplaces' => \App\Support\Format::number($plan->max_marketplaces),
                                            'products' => $plan->max_products !== null
                                                ? \App\Support\Format::number($plan->max_products)
                                                : __('mypolka.subscription.card.unlimited'),
                                        ]) }}
                                    </p>
                                    @if ($isAuthenticated)
                                        <a x-bind:href="annual ? '{{ route('plans.index', ['period' => 'annual']) }}' : '{{ route('plans.index') }}'"
                                            class="btn btn--filled pricing-card__cta">
                                            {{ __('mypolka.landing.pricing.choose') }}
                                            <x-svg.arrow-right aria-hidden="true" />
                                        </a>
                                    @else
                                        <a href="{{ route('register') }}" class="btn btn--filled pricing-card__cta">
                                            {{ __('mypolka.landing.pricing.choose') }}
                                            <x-svg.arrow-right aria-hidden="true" />
                                        </a>
                                    @endif
                                </article>
                            @endforeach
                        </div>
                    </div>
                @endif
            </section>

            <section class="section section--compact">
                <div class="container">
                    <div class="index-cta" data-reveal>
                        <div>
                            <h2>{{ __('mypolka.landing.cta.title') }}</h2>
                            <p>{{ __('mypolka.landing.cta.subtitle') }}</p>
                        </div>
                        <div class="index-cta__actions">
                            @if ($isAuthenticated)
                                <a href="{{ route('dashboard') }}" class="btn btn--filled">
                                    {{ __('mypolka.nav.dashboard') }}
                                    <x-svg.arrow-right aria-hidden="true" />
                                </a>
                                <a href="{{ route('profile.edit') }}" class="btn btn--outlined">{{ __('mypolka.nav.profile') }}</a>
                            @else
                                <a href="{{ route('register') }}" class="btn btn--filled">
                                    {{ __('mypolka.landing.cta.button') }}
                                    <x-svg.arrow-right aria-hidden="true" />
                                </a>
                                <a href="{{ route('login') }}" class="btn btn--outlined">{{ __('mypolka.nav.signIn') }}</a>
                            @endif
                        </div>
                    </div>
                </div>
            </section>
        </main>

        <footer class="site-footer">
            <div class="container footer-inner">
                <div class="footer-brand">
                    <a href="{{ route('home') }}" class="brand-wordmark" aria-label="{{ config('app.name', 'myPolka') }}">
                        <x-brand.wordmark />
                    </a>
                    <span>{{ __('mypolka.landing.footer.tagline') }}</span>
                </div>

                <nav class="footer-links" aria-label="{{ __('mypolka.nav.primary') }}">
                    <a href="#features">{{ __('mypolka.nav.features') }}</a>
                    <a href="#chapter-summary">{{ __('mypolka.nav.dashboard') }}</a>
                    <a href="#how-it-works">{{ __('mypolka.nav.howItWorks') }}</a>
                    <a href="#pricing">{{ __('mypolka.nav.pricing') }}</a>

                    @if ($isAuthenticated)
                        <a href="{{ route('dashboard') }}">{{ __('mypolka.nav.dashboard') }}</a>
                        <a href="{{ route('profile.edit') }}">{{ __('mypolka.nav.profile') }}</a>
                    @else
                        <a href="{{ route('login') }}">{{ __('mypolka.nav.signIn') }}</a>
                        <a href="{{ route('register') }}">{{ __('mypolka.nav.signUp') }}</a>
                    @endif
                </nav>

                <span class="footer-copy">&copy; {{ date('Y') }} my.polka</span>
            </div>
        </footer>
    </div>
@endsection
