<div class="rounded-2xl border border-gray-200 bg-white px-5 pt-5 pb-5 sm:px-6 sm:pt-6 dark:border-gray-800 dark:bg-white/3">
    <div class="mb-4 flex items-start justify-between gap-3">
        <div>
            <div class="flex items-center gap-2">
                <h3 class="text-lg font-semibold text-gray-800 dark:text-white/90">
                    {{ __('mypolka.dashboard.overview.stores.title') }}
                </h3>
                <x-ui.badge color="gray" x-show="!widgetsLoading" x-cloak x-text="stores.accounts_count"></x-ui.badge>
            </div>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                {{ __('mypolka.dashboard.overview.stores.subtitle') }}
            </p>
        </div>
        <x-ui.button as="a" href="{{ route('finance.index') }}" variant="ghost" size="sm" class="shrink-0">
            {{ __('mypolka.nav.finance') }}
            <x-svg.arrow-right class="size-4 rtl:rotate-180" />
        </x-ui.button>
    </div>

    <div x-show="widgetsLoading" class="overflow-hidden" aria-hidden="true">
        @for ($i = 0; $i < 4; $i++)
            <div class="flex items-center gap-4 border-b border-gray-100 py-3 last:border-b-0 dark:border-gray-800">
                <div class="flex flex-1 items-center gap-3">
                    <x-ui.skeleton class="size-2.5 rounded-full" />
                    <x-ui.skeleton class="h-3 w-40" />
                </div>
                <x-ui.skeleton class="hidden h-3 w-24 md:block" />
                <x-ui.skeleton class="hidden h-3 w-20 md:block" />
                <x-ui.skeleton class="h-3 w-14" />
            </div>
        @endfor
    </div>

    <div x-show="!widgetsLoading" x-cloak>
        <div x-show="stores.rows.length === 0" class="flex flex-col items-center justify-center py-10 text-center">
            <div class="flex size-12 items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                <x-svg.box class="size-6" />
            </div>
            <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">
                {{ __('mypolka.dashboard.overview.stores.empty') }}
            </p>
        </div>

        <div x-show="stores.rows.length > 0" class="overflow-x-auto">
            <table class="min-w-full text-left">
                <thead>
                    <tr class="border-b border-gray-100 dark:border-gray-800">
                        <th class="pb-3 text-xs font-medium text-gray-500 dark:text-gray-400">
                            {{ __('mypolka.cabinet.columns.store') }}
                        </th>
                        <th class="px-3 pb-3 text-right text-xs font-medium whitespace-nowrap text-gray-500 dark:text-gray-400">
                            {{ __('mypolka.cabinet.columns.revenue') }}
                        </th>
                        <th class="px-3 pb-3 text-right text-xs font-medium whitespace-nowrap text-gray-500 dark:text-gray-400">
                            {{ __('mypolka.cabinet.columns.profit') }}
                        </th>
                        <th class="px-3 pb-3 text-right text-xs font-medium whitespace-nowrap text-gray-500 dark:text-gray-400">
                            {{ __('mypolka.cabinet.columns.margin') }}
                        </th>
                        <th class="pb-3 pl-3 text-right text-xs font-medium whitespace-nowrap text-gray-500 dark:text-gray-400">
                            {{ __('mypolka.cabinet.columns.share') }}
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    <template x-for="row in stores.rows" :key="row.id">
                        <tr>
                            <td class="py-3 pr-3">
                                <div class="flex items-center gap-2.5">
                                    <span class="size-2 shrink-0 rounded-full" x-bind:class="row.dot_class"></span>
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-medium text-gray-800 dark:text-white/90" x-text="row.name"></p>
                                        <p class="mt-0.5 text-xs uppercase tracking-wide text-gray-400" x-text="row.code"></p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-3 py-3 text-right text-sm tabular-nums text-gray-700 dark:text-gray-200"
                                x-text="row.revenue"></td>
                            <td class="px-3 py-3 text-right text-sm tabular-nums"
                                x-bind:class="row.profit_raw >= 0
                                    ? 'text-success-600 dark:text-success-500'
                                    : 'text-error-600 dark:text-error-500'"
                                x-text="row.profit"></td>
                            <td class="px-3 py-3 text-right text-sm tabular-nums text-gray-600 dark:text-gray-300"
                                x-text="row.margin"></td>
                            <td class="pl-3 py-3 text-right">
                                <div class="ml-auto min-w-24">
                                    <p class="text-sm tabular-nums text-gray-700 dark:text-gray-200" x-text="row.share_formatted"></p>
                                    <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
                                        <div class="h-full rounded-full bg-brand-500" x-bind:style="{ width: row.share + '%' }"></div>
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
