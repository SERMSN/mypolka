@props(['chart'])

<div class="flex h-full flex-col rounded-2xl border border-gray-200 bg-white px-5 pt-5 pb-5 sm:px-6 sm:pt-6 dark:border-gray-800 dark:bg-white/3">
    <div class="mb-4">
        <h3 class="text-lg font-semibold text-gray-800 dark:text-white/90">
            {{ __('mypolka.dashboard.charts.marketplaces.title') }}
        </h3>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            {{ __('mypolka.dashboard.charts.marketplaces.subtitle') }}
        </p>
    </div>

    @if (count($chart['series']) > 0)
        <div data-dashboard-chart="seller-marketplaces" data-config="{{ json_encode($chart) }}"></div>
    @else
        <div class="flex flex-1 flex-col items-center justify-center rounded-xl border border-dashed border-gray-200 px-6 py-12 text-center dark:border-gray-800">
            <div class="flex size-12 items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                <x-svg.target class="size-6" />
            </div>
            <p class="mt-4 text-sm font-medium text-gray-800 dark:text-white/90">
                {{ __('mypolka.dashboard.charts.marketplaces.emptyTitle') }}
            </p>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                {{ __('mypolka.dashboard.charts.marketplaces.emptyText') }}
            </p>
        </div>
    @endif
</div>
