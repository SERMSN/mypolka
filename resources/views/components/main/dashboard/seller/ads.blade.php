<div class="flex h-full flex-col rounded-2xl border border-gray-200 bg-white px-5 pt-5 pb-5 sm:px-6 sm:pt-6 dark:border-gray-800 dark:bg-white/3">
    <div class="mb-4">
        <div class="flex items-baseline justify-between gap-3">
            <h3 class="text-lg font-semibold text-gray-800 dark:text-white/90">
                {{ __('mypolka.dashboard.overview.ads.title') }}
            </h3>
            <span class="text-xs text-gray-500 dark:text-gray-400">
                {{ __('mypolka.dashboard.overview.ads.subtitle') }}
            </span>
        </div>
    </div>

    <div x-show="loading" class="flex flex-1 items-center justify-center gap-4 py-2" aria-hidden="true">
        <x-ui.skeleton class="size-24 rounded-full" />
        <div class="flex-1 space-y-3">
            <x-ui.skeleton class="h-3 w-24" />
            <x-ui.skeleton class="h-3 w-20" />
            <x-ui.skeleton class="h-3 w-full max-w-40" />
        </div>
    </div>

    <div x-show="!loading" x-cloak class="flex flex-1 items-center justify-center gap-4 py-1">
        <div class="relative flex size-24 shrink-0 items-center justify-center rounded-full p-2.5"
            x-bind:style="adsGaugeStyle()">
            <div class="flex size-full items-center justify-center rounded-full bg-white dark:bg-gray-800">
                <span class="text-sm font-semibold text-gray-800 dark:text-white/90" x-text="ads.drr"></span>
            </div>
        </div>

        <div class="min-w-0 flex-1 space-y-2">
            <div class="flex items-center justify-between gap-3 text-sm">
                <span class="text-gray-500 dark:text-gray-400">{{ __('mypolka.dashboard.overview.ads.spend') }}</span>
                <span class="text-right font-semibold text-gray-800 dark:text-white/90" x-text="ads.spend"></span>
            </div>
            <div class="flex items-center justify-between gap-3 text-sm">
                <span class="text-gray-500 dark:text-gray-400">{{ __('mypolka.dashboard.overview.ads.threshold') }}</span>
                <span class="font-semibold text-gray-800 dark:text-white/90" x-text="ads.threshold + '%'"></span>
            </div>
            <p class="text-xs leading-5 text-gray-500 dark:text-gray-400">
                {{ __('mypolka.dashboard.overview.ads.hint') }}
            </p>
        </div>
    </div>
</div>
