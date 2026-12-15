@props(['chart'])
@php
    $hasData = collect($chart['data'])->sum() > 0;
@endphp

<div class="rounded-2xl border border-gray-200 bg-white px-5 pt-5 pb-5 sm:px-6 sm:pt-6 dark:border-gray-800 dark:bg-white/3">
    <div class="mb-4">
        <h3 class="text-lg font-semibold text-gray-800 dark:text-white/90">
            {{ __('mypolka.dashboard.charts.revenue.title') }}
        </h3>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            {{ __('mypolka.dashboard.charts.revenue.subtitle') }}
        </p>
    </div>

    @if ($hasData)
        <div data-dashboard-chart="seller-revenue" data-config="{{ json_encode($chart) }}"></div>
    @else
        <div class="flex min-h-64 flex-col items-center justify-center rounded-xl border border-dashed border-gray-200 px-6 text-center dark:border-gray-800">
            <div class="flex size-12 items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                <x-svg.bar-chart class="size-6" />
            </div>
            <p class="mt-4 text-sm font-medium text-gray-800 dark:text-white/90">
                {{ __('mypolka.dashboard.charts.revenue.emptyTitle') }}
            </p>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                {{ __('mypolka.dashboard.charts.revenue.emptyText') }}
            </p>
        </div>
    @endif
</div>
