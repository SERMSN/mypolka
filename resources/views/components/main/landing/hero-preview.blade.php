@php
    $locale = str_replace('_', '-', app()->getLocale());
    $startMonth = \Carbon\CarbonImmutable::now()->startOfMonth()->subMonths(5);
    $categories = [];

    for ($i = 0; $i < 6; $i++) {
        $categories[] = \App\Support\Format::shortMonth($startMonth->copy()->addMonths($i));
    }

    $chart = [
        'categories' => $categories,
        'data' => [210000, 260000, 240000, 330000, 380000, 452960],
        'seriesName' => __('mypolka.landing.preview.series'),
        'locale' => $locale,
        'height' => 162,
        'fontFamily' => 'Inter, sans-serif',
        'color' => '#465FFF',
    ];

    $stats = [
        [
            'label' => __('mypolka.landing.preview.revenue'),
            'value' => \App\Support\Format::currency(452960),
            'change' => \App\Support\Format::percent(12.8, 1),
        ],
        [
            'label' => __('mypolka.landing.preview.orders'),
            'value' => \App\Support\Format::number(53),
            'change' => \App\Support\Format::percent(9.4, 1),
        ],
        [
            'label' => __('mypolka.landing.preview.average'),
            'value' => \App\Support\Format::currency(8546),
            'change' => \App\Support\Format::percent(4.1, 1),
        ],
    ];

    $marketplaceSeries = [1250000, 1120000, 850000];
    $marketplaceTotal = array_sum($marketplaceSeries);
    $marketplaceLegend = collect(config('marketplaces'))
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

    $marketplaceChart = [
        'labels' => $marketplaceLegend->pluck('label')->all(),
        'series' => $marketplaceSeries,
        'colors' => $marketplaceLegend->pluck('color')->all(),
        'locale' => $locale,
        'showLegend' => false,
        'height' => 128,
        'fontFamily' => 'Inter, sans-serif',
        'strokeLight' => 'rgba(255,255,255,.9)',
        'strokeDark' => 'rgba(11,18,38,.85)',
        'donutSize' => '70%',
    ];
@endphp

<div class="hero-visual" aria-label="{{ __('mypolka.landing.preview.caption') }}">
    <div class="visual-aura"></div>

    <div class="float-chip float-chip-top">
        <span class="chip-icon">
            <x-svg.bar-chart class="size-3.5" aria-hidden="true" />
        </span>
        <span>
            <small>{{ $stats[0]['label'] }}</small>
            <strong>{{ $stats[0]['value'] }}</strong>
        </span>
    </div>

    <div class="app-window">
        <div class="app-topbar">
            <span class="app-brand">
                <img src="{{ asset('assets/images/logo/mypolka-mark.svg') }}" alt="">
                myPolka<span class="brand-dot">.</span>
            </span>

            <span class="app-context">
                {{ __('mypolka.landing.preview.title') }}
                <x-svg.chevron-down class="size-3" aria-hidden="true" />
            </span>

            <span class="period-pill">{{ __('mypolka.landing.preview.periodShort') }}</span>
        </div>

        <div class="mini-stats">
            @foreach ($stats as $stat)
                <div class="mini-stat">
                    <small>{{ $stat['label'] }}</small>
                    <strong>{{ $stat['value'] }}</strong>
                    <span class="delta">
                        <x-svg.arrow-up aria-hidden="true" />
                        {{ $stat['change'] }}
                    </span>
                </div>
            @endforeach
        </div>

        <div class="app-charts">
            <div class="app-panel">
                <div class="panel-head">
                    <span>{{ __('mypolka.dashboard.charts.revenue.title') }}</span>
                    <span>{{ __('mypolka.landing.preview.period') }}</span>
                </div>

                <div class="app-chart"
                    data-dashboard-chart="landing-revenue"
                    data-config="{{ json_encode($chart) }}"></div>
            </div>

            <div class="app-panel donut-panel">
                <div class="panel-head">
                    <span>{{ __('mypolka.landing.bento.marketplaces') }}</span>
                </div>

                <div class="app-donut-wrap">
                    <div class="app-donut"
                        data-dashboard-chart="seller-marketplaces"
                        data-config="{{ json_encode($marketplaceChart) }}"></div>

                    <div class="donut-center">
                        <strong>{{ $marketplaceLegend->count() }}</strong>
                        <small>{{ __('mypolka.landing.preview.platformsUnit') }}</small>
                    </div>
                </div>

                <ul class="donut-legend">
                    @foreach ($marketplaceLegend as $marketplace)
                        <li>
                            <span class="dot {{ $marketplace['dot'] }}"></span>
                            {{ $marketplace['label'] }}
                            <b>{{ $marketplace['share'] }}%</b>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>

    <div class="float-chip float-chip-bottom">
        <span class="platform-dots">
            @foreach ($marketplaceLegend as $marketplace)
                <span class="dot {{ $marketplace['dot'] }}"></span>
            @endforeach
        </span>
        <span>
            <small>{{ __('mypolka.landing.preview.inOneWorkspace') }}</small>
            <strong>{{ __('mypolka.landing.preview.threeMarketplaces') }}</strong>
        </span>
    </div>
</div>
