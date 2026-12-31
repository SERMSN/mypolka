@php
    $skeletonHeights = [34, 52, 43, 66, 57, 78, 62, 90, 72, 58, 82, 69, 48, 64, 55, 73];
@endphp

<div class="rounded-2xl border border-gray-200 bg-white px-5 pt-5 pb-5 sm:px-6 sm:pt-6 dark:border-gray-800 dark:bg-white/3">
    <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <h3 class="text-lg font-semibold text-gray-800 dark:text-white/90">
                {{ __('mypolka.dashboard.overview.chart.title') }}
            </h3>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400"
                x-text="meta.period === '1d' ? labels.chartHourlySubtitle : labels.chartSubtitle">
                {{ __('mypolka.dashboard.overview.chart.subtitle') }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" aria-pressed="true"
                x-bind:aria-pressed="showPrevious ? 'true' : 'false'"
                x-bind:disabled="loading || !hasRevenueChartData()"
                x-on:click="togglePrevious()"
                x-bind:class="showPrevious
                    ? 'border-brand-200 bg-brand-50 text-brand-600 dark:border-brand-500/30 dark:bg-brand-500/10 dark:text-brand-400'
                    : 'border-gray-200 bg-white text-gray-500 hover:bg-gray-50 hover:text-gray-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400 dark:hover:text-gray-200'"
                class="inline-flex h-8 items-center rounded-lg border px-2.5 text-xs font-medium whitespace-nowrap transition-colors disabled:pointer-events-none disabled:opacity-50">
                {{ __('mypolka.dashboard.overview.chart.previous') }}
            </button>

            <div class="flex items-center gap-0.5 rounded-xl border border-gray-200 bg-gray-50 p-1 dark:border-gray-800 dark:bg-white/[0.03]"
                role="group" aria-label="{{ __('mypolka.dashboard.overview.chart.title') }}">
                <button type="button" aria-pressed="true"
                    x-bind:aria-pressed="chartTab === 'revenue' ? 'true' : 'false'"
                    x-bind:disabled="loading || !hasRevenueChartData()"
                    x-on:click="setChartTab('revenue')"
                    x-bind:class="chartTab === 'revenue'
                        ? 'bg-white text-gray-900 shadow-theme-xs dark:bg-gray-900 dark:text-white'
                        : 'text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200'"
                    class="inline-flex h-8 items-center rounded-lg px-2.5 text-xs font-medium whitespace-nowrap transition-colors disabled:pointer-events-none disabled:opacity-50">
                    {{ __('mypolka.dashboard.overview.chart.revenue') }}
                </button>
                <button type="button" aria-pressed="false"
                    x-bind:aria-pressed="chartTab === 'profit' ? 'true' : 'false'"
                    x-bind:disabled="loading || !hasRevenueChartData()"
                    x-on:click="setChartTab('profit')"
                    x-bind:class="chartTab === 'profit'
                        ? 'bg-white text-gray-900 shadow-theme-xs dark:bg-gray-900 dark:text-white'
                        : 'text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200'"
                    class="inline-flex h-8 items-center rounded-lg px-2.5 text-xs font-medium whitespace-nowrap transition-colors disabled:pointer-events-none disabled:opacity-50">
                    {{ __('mypolka.dashboard.overview.chart.profit') }}
                </button>
            </div>
        </div>
    </div>

    <div x-show="loading" class="flex h-[330px] items-end gap-2 px-2 pt-6 pb-8" aria-hidden="true">
        @foreach ($skeletonHeights as $height)
            <x-ui.skeleton class="flex-1 rounded-t-lg" style="height: {{ $height }}%" />
        @endforeach
    </div>

    <div x-ref="revenueChart" x-show="!loading && hasRevenueChartData()" x-cloak class="min-h-[330px]"></div>

    <div x-show="!loading && !hasRevenueChartData()" x-cloak
        class="flex min-h-[330px] flex-col items-center justify-center rounded-xl border border-dashed border-gray-200 px-6 text-center dark:border-gray-800">
        <div class="flex size-12 items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400">
            <x-svg.bar-chart class="size-6" />
        </div>
        <p class="mt-4 text-sm font-medium text-gray-800 dark:text-white/90">
            {{ __('mypolka.dashboard.overview.chart.emptyTitle') }}
        </p>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            {{ __('mypolka.dashboard.overview.chart.emptyText') }}
        </p>
    </div>
</div>
