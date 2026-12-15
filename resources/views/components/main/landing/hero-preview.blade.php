@php
    $locale = str_replace('_', '-', app()->getLocale());
    $startMonth = \Carbon\CarbonImmutable::now()->startOfMonth()->subMonths(5);
    $categories = [];

    for ($i = 0; $i < 6; $i++) {
        $categories[] = \App\Support\Format::shortMonth($startMonth->copy()->addMonths($i));
    }

    $chart = [
        'categories' => $categories,
        'data' => [420000, 510000, 390000, 620000, 580000, 740000],
        'seriesName' => __('mypolka.landing.preview.series'),
        'locale' => $locale,
    ];

    $stats = [
        [
            'label' => __('mypolka.landing.preview.revenue'),
            'value' => \App\Support\Format::currency(3260000),
            'change' => \App\Support\Format::percent(18.2, 1, true),
        ],
        [
            'label' => __('mypolka.landing.preview.orders'),
            'value' => \App\Support\Format::number(1284),
            'change' => \App\Support\Format::percent(9.4, 1, true),
        ],
        [
            'label' => __('mypolka.landing.preview.average'),
            'value' => \App\Support\Format::currency(2540),
            'change' => \App\Support\Format::percent(4.1, 1, true),
        ],
    ];

    $marketplaceLegend = collect(config('marketplaces'))
        ->map(fn ($marketplace) => [
            'label' => __($marketplace['label']),
            'dot' => $marketplace['dot_class'],
            'color' => $marketplace['color'],
        ])
        ->values();

    $marketplaceChart = [
        'labels' => $marketplaceLegend->pluck('label')->all(),
        'series' => [1250000, 1120000, 860000],
        'colors' => $marketplaceLegend->pluck('color')->all(),
        'locale' => $locale,
        'showLegend' => false,
        'height' => 170,
    ];
@endphp

<div class="relative mx-auto w-full max-w-xl lg:max-w-none">
    <div class="rounded-3xl border border-gray-200 bg-white p-2 shadow-theme-xl dark:border-gray-800 dark:bg-gray-900">
        <div class="overflow-hidden rounded-2xl border border-gray-100 bg-gray-50/60 dark:border-gray-800 dark:bg-white/[0.02]">
            <div class="flex items-center justify-between border-b border-gray-100 bg-white px-4 py-3 dark:border-gray-800 dark:bg-gray-900">
                <div class="flex items-center gap-2">
                    <span class="size-2.5 rounded-full bg-error-500"></span>
                    <span class="size-2.5 rounded-full bg-warning-500"></span>
                    <span class="size-2.5 rounded-full bg-success-500"></span>
                </div>
                <span class="text-[11px] font-medium tracking-wide text-gray-400">
                    {{ __('mypolka.landing.preview.window') }}
                </span>
            </div>

            <div class="p-4 sm:p-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <p class="text-sm font-semibold text-gray-900 dark:text-white">
                            {{ __('mypolka.landing.preview.title') }}
                        </p>
                        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                            {{ __('mypolka.landing.preview.period') }}
                        </p>
                    </div>
                    <x-ui.badge color="success" size="sm">
                        {{ \App\Support\Format::percent(18.2, 1, true) }}
                    </x-ui.badge>
                </div>

                <div class="mt-4 grid grid-cols-3 gap-2">
                    @foreach ($stats as $stat)
                        <div class="rounded-xl border border-gray-100 bg-white p-3 dark:border-gray-800 dark:bg-white/[0.03]">
                            <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400">{{ $stat['label'] }}</p>
                            <p class="mt-1 text-sm font-semibold text-gray-900 sm:text-base dark:text-white">{{ $stat['value'] }}</p>
                            <p class="mt-1 text-[11px] font-medium text-success-600 dark:text-success-500">{{ $stat['change'] }}</p>
                        </div>
                    @endforeach
                </div>

                <div class="mt-4 rounded-xl border border-gray-100 bg-white px-2 pt-3 pb-1 dark:border-gray-800 dark:bg-white/[0.03]">
                    <div data-dashboard-chart="landing-revenue" data-config="{{ json_encode($chart) }}"></div>
                </div>

                <div class="mt-4 rounded-xl border border-gray-100 bg-white p-3 dark:border-gray-800 dark:bg-white/[0.03]">
                    <p class="px-1 text-[11px] font-medium tracking-wide text-gray-400 uppercase">
                        {{ __('mypolka.landing.preview.marketplaceTitle') }}
                    </p>

                    <div class="mt-2 grid grid-cols-1 items-center gap-2 sm:grid-cols-2">
                        <div data-dashboard-chart="seller-marketplaces" data-config="{{ json_encode($marketplaceChart) }}"></div>

                        <div class="flex flex-col gap-2 px-2">
                            @foreach ($marketplaceLegend as $marketplace)
                                <div class="flex items-center gap-2 text-xs text-gray-600 dark:text-gray-400">
                                    <span class="size-2 shrink-0 rounded-full {{ $marketplace['dot'] }}"></span>
                                    {{ $marketplace['label'] }}
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="mt-3 flex items-center gap-2 text-[11px] text-gray-400">
                    <span class="size-1.5 rounded-full bg-success-500"></span>
                    {{ __('mypolka.landing.preview.caption') }}
                </div>
            </div>
        </div>
    </div>
</div>
