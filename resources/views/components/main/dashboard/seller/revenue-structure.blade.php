<div class="flex h-full flex-col rounded-2xl border border-gray-200 bg-white px-5 pt-5 pb-5 sm:px-6 sm:pt-6 dark:border-gray-800 dark:bg-white/3">
    <div class="mb-4">
        <div class="flex items-baseline justify-between gap-3">
            <h3 class="text-lg font-semibold text-gray-800 dark:text-white/90">
                {{ __('mypolka.dashboard.overview.structure.title') }}
            </h3>
            <span class="text-xs text-gray-500 dark:text-gray-400">
                {{ __('mypolka.dashboard.overview.structure.subtitle') }}
            </span>
        </div>
    </div>

    <div x-show="widgetsLoading" class="flex flex-1 flex-col items-center justify-center gap-4 py-2" aria-hidden="true">
        <x-ui.skeleton class="size-28 rounded-full" />
        <div class="w-full max-w-64 space-y-3">
            @for ($i = 0; $i < 4; $i++)
                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <x-ui.skeleton class="size-2 rounded-full" />
                        <x-ui.skeleton class="h-3 w-20" />
                    </div>
                    <x-ui.skeleton class="h-3 w-14" />
                </div>
            @endfor
        </div>
    </div>

    <div x-show="!widgetsLoading && revenueStructure.segments.length > 0" x-cloak
        class="flex flex-1 flex-col items-center justify-center gap-5 py-1">
        <div class="relative flex size-28 shrink-0 items-center justify-center rounded-full p-2.5"
            x-bind:style="donutStyle(revenueStructure.segments)">
            <div class="flex size-full items-center justify-center rounded-full bg-white dark:bg-gray-800">
                <span class="max-w-16 text-center text-[10px] leading-tight font-semibold text-gray-700 dark:text-gray-200"
                    x-text="formatCompactCurrency(revenueStructure.total_raw)"></span>
            </div>
        </div>

        <div class="w-full min-w-0 space-y-2.5">
            <template x-for="segment in revenueStructure.segments" :key="segment.key">
                <div class="flex items-center justify-between gap-3 text-xs">
                    <div class="flex min-w-0 items-center gap-2">
                        <span class="size-2 shrink-0 rounded-full" x-bind:style="{ backgroundColor: segment.color }"></span>
                        <span class="truncate text-gray-600 dark:text-gray-300" x-text="segment.label"></span>
                    </div>
                    <div class="flex shrink-0 items-center gap-2">
                        <span class="text-gray-500 dark:text-gray-400" x-text="segment.percent_formatted"></span>
                        <span class="font-medium tabular-nums text-gray-700 dark:text-gray-200"
                            x-text="formatCompactCurrency(segment.value_raw)"></span>
                    </div>
                </div>
            </template>
        </div>
    </div>

    <div x-show="!widgetsLoading && revenueStructure.segments.length === 0" x-cloak
        class="flex flex-1 items-center justify-center py-8 text-center text-sm text-gray-500 dark:text-gray-400">
        {{ __('mypolka.dashboard.overview.structure.empty') }}
    </div>
</div>
