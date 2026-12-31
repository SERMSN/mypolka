<div class="flex h-full flex-col rounded-2xl border border-gray-200 bg-white px-5 pt-5 pb-5 sm:px-6 sm:pt-6 dark:border-gray-800 dark:bg-white/3">
    <div class="mb-4">
        <div class="flex items-baseline justify-between gap-3">
            <h3 class="text-lg font-semibold text-gray-800 dark:text-white/90">
                {{ __('mypolka.dashboard.overview.abc.title') }}
            </h3>
            <span class="text-xs text-gray-500 dark:text-gray-400">
                {{ __('mypolka.dashboard.overview.abc.subtitle') }}
            </span>
        </div>
    </div>

    <div x-show="widgetsLoading" class="flex-1 space-y-4 py-2" aria-hidden="true">
        <x-ui.skeleton class="h-2.5 w-full rounded-full" />
        @for ($i = 0; $i < 3; $i++)
            <div class="flex items-center justify-between gap-3">
                <x-ui.skeleton class="h-3 w-24" />
                <x-ui.skeleton class="h-3 w-20" />
            </div>
        @endfor
    </div>

    <div x-show="!widgetsLoading && !abc.has_data" x-cloak class="flex flex-1 items-center justify-center py-6 text-center text-sm text-gray-500 dark:text-gray-400">
        {{ __('mypolka.dashboard.overview.abc.empty') }}
    </div>

    <div x-show="!widgetsLoading && abc.has_data" x-cloak class="flex flex-1 flex-col justify-center py-1">
        <div class="flex h-2.5 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
            <div class="h-full bg-brand-500" x-bind:style="{ width: abc.a.share + '%' }"></div>
            <div class="h-full bg-warning-500" x-bind:style="{ width: abc.b.share + '%' }"></div>
            <div class="h-full bg-gray-300 dark:bg-gray-600" x-bind:style="{ width: abc.c.share + '%' }"></div>
        </div>

        <div class="mt-4 space-y-2.5 text-xs">
            <div class="flex items-center justify-between gap-3">
                <span class="flex items-center gap-2 text-gray-600 dark:text-gray-300">
                    <span class="size-2 rounded-full bg-brand-500"></span>
                    {{ __('mypolka.dashboard.overview.abc.group_a') }}
                </span>
                <span class="flex items-center gap-2">
                    <span class="font-medium tabular-nums text-gray-700 dark:text-gray-200" x-text="abc.a.count"></span>
                    <span class="text-gray-400">{{ __('mypolka.cabinet.units.sku') }}</span>
                    <span class="w-12 text-right text-gray-500 dark:text-gray-400" x-text="abc.a.share_formatted"></span>
                </span>
            </div>
            <div class="flex items-center justify-between gap-3">
                <span class="flex items-center gap-2 text-gray-600 dark:text-gray-300">
                    <span class="size-2 rounded-full bg-warning-500"></span>
                    {{ __('mypolka.dashboard.overview.abc.group_b') }}
                </span>
                <span class="flex items-center gap-2">
                    <span class="font-medium tabular-nums text-gray-700 dark:text-gray-200" x-text="abc.b.count"></span>
                    <span class="text-gray-400">{{ __('mypolka.cabinet.units.sku') }}</span>
                    <span class="w-12 text-right text-gray-500 dark:text-gray-400" x-text="abc.b.share_formatted"></span>
                </span>
            </div>
            <div class="flex items-center justify-between gap-3">
                <span class="flex items-center gap-2 text-gray-600 dark:text-gray-300">
                    <span class="size-2 rounded-full bg-gray-300 dark:bg-gray-500"></span>
                    {{ __('mypolka.dashboard.overview.abc.group_c') }}
                </span>
                <span class="flex items-center gap-2">
                    <span class="font-medium tabular-nums text-gray-700 dark:text-gray-200" x-text="abc.c.count"></span>
                    <span class="text-gray-400">{{ __('mypolka.cabinet.units.sku') }}</span>
                    <span class="w-12 text-right text-gray-500 dark:text-gray-400" x-text="abc.c.share_formatted"></span>
                </span>
            </div>
        </div>

        <div x-show="abc.top.length > 0" class="mt-4 border-t border-gray-100 pt-3 dark:border-gray-800">
            <p class="text-[11px] font-medium tracking-wide text-gray-400 uppercase">
                {{ __('mypolka.dashboard.overview.abc.top_title') }}
            </p>
            <div class="mt-2 space-y-1.5">
                <template x-for="item in abc.top" :key="item.name + item.short_label">
                    <div class="flex items-center justify-between gap-3 text-xs">
                        <span class="min-w-0 truncate text-gray-600 dark:text-gray-300">
                            <span x-text="item.name"></span>
                            <span class="text-gray-400" x-text="' · ' + item.short_label"></span>
                        </span>
                        <span class="shrink-0 text-gray-500 dark:text-gray-400" x-text="item.share_formatted"></span>
                    </div>
                </template>
            </div>
        </div>
    </div>
</div>
