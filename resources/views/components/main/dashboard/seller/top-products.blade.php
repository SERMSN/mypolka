<div class="flex h-full flex-col rounded-2xl border border-gray-200 bg-white px-5 pt-5 pb-5 sm:px-6 sm:pt-6 dark:border-gray-800 dark:bg-white/3">
    <div class="mb-4 flex items-start justify-between gap-3">
        <div>
            <h3 class="text-lg font-semibold text-gray-800 dark:text-white/90">
                {{ __('mypolka.dashboard.overview.top_products.title') }}
            </h3>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                {{ __('mypolka.dashboard.overview.top_products.subtitle') }}
            </p>
        </div>
        <x-ui.button as="a" href="{{ route('products.index') }}" variant="outline" size="sm" class="shrink-0">
            {{ __('mypolka.dashboard.overview.top_products.all') }}
        </x-ui.button>
    </div>

    <div x-show="widgetsLoading" class="flex-1 overflow-hidden" aria-hidden="true">
        @for ($i = 0; $i < 6; $i++)
            <div class="flex items-center gap-4 border-b border-gray-100 py-3 last:border-b-0 dark:border-gray-800">
                <x-ui.skeleton class="size-10 shrink-0 rounded-lg" />
                <div class="flex-1">
                    <x-ui.skeleton class="h-3 w-36" />
                    <x-ui.skeleton class="mt-2 h-2.5 w-24" />
                </div>
                <x-ui.skeleton class="hidden h-3 w-20 sm:block" />
                <x-ui.skeleton class="hidden h-3 w-16 sm:block" />
                <x-ui.skeleton class="h-3 w-14" />
            </div>
        @endfor
    </div>

    <div x-show="!widgetsLoading" x-cloak class="flex-1">
        <div x-show="topProducts.length === 0" class="flex h-full flex-col items-center justify-center py-10 text-center">
            <div class="flex size-12 items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                <x-svg.box class="size-6" />
            </div>
            <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">
                {{ __('mypolka.dashboard.overview.top_products.empty') }}
            </p>
        </div>

        <div x-show="topProducts.length > 0" class="overflow-x-auto">
            <table class="min-w-full text-left">
                <thead>
                    <tr class="border-b border-gray-100 dark:border-gray-800">
                        <th class="pb-3 text-xs font-medium whitespace-nowrap text-gray-500 dark:text-gray-400">
                            {{ __('mypolka.cabinet.columns.product') }}
                        </th>
                        <th class="px-3 pb-3 text-right text-xs font-medium whitespace-nowrap text-gray-500 dark:text-gray-400">
                            {{ __('mypolka.cabinet.columns.units') }}
                        </th>
                        <th class="px-3 pb-3 text-right text-xs font-medium whitespace-nowrap text-gray-500 dark:text-gray-400">
                            {{ __('mypolka.cabinet.columns.revenue') }}
                        </th>
                        <th class="px-3 pb-3 text-right text-xs font-medium whitespace-nowrap text-gray-500 dark:text-gray-400">
                            {{ __('mypolka.cabinet.columns.margin') }}
                        </th>
                        <th class="px-3 pb-3 text-right text-xs font-medium whitespace-nowrap text-gray-500 dark:text-gray-400">
                            {{ __('mypolka.dashboard.overview.feed.drr') }}
                        </th>
                        <th class="pb-3 pl-3 text-right text-xs font-medium whitespace-nowrap text-gray-500 dark:text-gray-400">
                            {{ __('mypolka.cabinet.columns.stock') }}
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    <template x-for="row in topProducts" :key="row.id">
                        <tr>
                            <td class="py-3 pr-3 align-middle">
                                <div class="flex items-center gap-3">
                                    <div class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-gray-100 text-xs font-semibold text-gray-500 dark:bg-gray-800 dark:text-gray-300"
                                        x-text="row.initials"></div>
                                    <div class="min-w-0">
                                        <p class="max-w-56 truncate text-sm font-medium text-gray-800 dark:text-white/90"
                                            x-text="row.name"></p>
                                        <p class="mt-1 flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                                            <span class="size-1.5 shrink-0 rounded-full" x-bind:class="row.marketplace.dot_class"></span>
                                            <span x-text="row.marketplace.short_label"></span>
                                            <span class="text-gray-300 dark:text-gray-600">·</span>
                                            <span x-text="row.sku"></span>
                                        </p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-3 py-3 text-right text-sm tabular-nums text-gray-600 dark:text-gray-300" x-text="row.units"></td>
                            <td class="px-3 py-3 text-right text-sm font-medium tabular-nums text-gray-800 dark:text-white/90"
                                x-text="row.revenue"></td>
                            <td class="px-3 py-3 text-right text-sm tabular-nums text-gray-600 dark:text-gray-300" x-text="row.margin"></td>
                            <td class="px-3 py-3 text-right text-sm tabular-nums text-gray-600 dark:text-gray-300" x-text="row.drr"></td>
                            <td class="pl-3 py-3 text-right">
                                <div class="min-w-20">
                                    <p class="text-sm tabular-nums text-gray-700 dark:text-gray-200"
                                        x-text="row.stock_days || '—'"></p>
                                    <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
                                        <div class="h-full rounded-full"
                                            x-bind:class="row.stock_tone === 'error'
                                                ? 'bg-error-500'
                                                : (row.stock_tone === 'warning'
                                                    ? 'bg-warning-500'
                                                    : (row.stock_tone === 'success' ? 'bg-success-500' : 'bg-gray-300'))"
                                            x-bind:style="{ width: row.stock_width + '%' }"></div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>
</div>
