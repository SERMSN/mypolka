<div class="flex h-full flex-col rounded-2xl border border-gray-200 bg-white px-5 pt-5 pb-5 sm:px-6 sm:pt-6 dark:border-gray-800 dark:bg-white/3">
    <div class="mb-4">
        <div class="flex items-baseline justify-between gap-3">
            <h3 class="text-lg font-semibold text-gray-800 dark:text-white/90">
                {{ __('mypolka.dashboard.overview.stocks.title') }}
            </h3>
            <span class="text-xs text-gray-500 dark:text-gray-400">
                {{ __('mypolka.dashboard.overview.stocks.subtitle') }}
            </span>
        </div>
    </div>

    <div x-show="widgetsLoading" class="flex flex-1 flex-col justify-center gap-4 py-2" aria-hidden="true">
        @for ($i = 0; $i < 4; $i++)
            <div class="flex items-center justify-between gap-3">
                <x-ui.skeleton class="h-3 w-24" />
                <x-ui.skeleton class="h-3 w-16" />
            </div>
        @endfor
    </div>

    <div x-show="!widgetsLoading" x-cloak class="flex flex-1 flex-col justify-center gap-4 py-1">
        <div class="flex items-center justify-between gap-3 text-sm">
            <span class="flex items-center gap-2 text-gray-600 dark:text-gray-300">
                <span class="size-2 rounded-full bg-error-500"></span>
                {{ __('mypolka.cabinet.stocks.cards.deficit') }}
            </span>
            <span class="font-semibold tabular-nums"
                x-bind:class="stocks.deficit_raw > 0 ? 'text-error-500' : 'text-gray-800 dark:text-white/90'"
                x-text="stocks.deficit"></span>
        </div>
        <div class="flex items-center justify-between gap-3 text-sm">
            <span class="flex items-center gap-2 text-gray-600 dark:text-gray-300">
                <span class="size-2 rounded-full bg-warning-500"></span>
                {{ __('mypolka.cabinet.stocks.cards.in_transit') }}
            </span>
            <span class="font-semibold tabular-nums text-gray-800 dark:text-white/90" x-text="stocks.in_transit"></span>
        </div>
        <div class="flex items-center justify-between gap-3 text-sm">
            <span class="flex items-center gap-2 text-gray-600 dark:text-gray-300">
                <span class="size-2 rounded-full bg-success-500"></span>
                {{ __('mypolka.cabinet.stocks.cards.available') }}
            </span>
            <span class="font-semibold tabular-nums text-gray-800 dark:text-white/90" x-text="stocks.available"></span>
        </div>
        <div class="flex items-center justify-between gap-3 text-sm">
            <span class="text-gray-600 dark:text-gray-300">
                {{ __('mypolka.cabinet.stocks.cards.average_days') }}
            </span>
            <span class="font-semibold tabular-nums text-gray-800 dark:text-white/90" x-text="stocks.average_days"></span>
        </div>
    </div>
</div>
