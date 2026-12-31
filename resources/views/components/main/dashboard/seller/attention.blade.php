<div class="flex h-full flex-col rounded-2xl border border-gray-200 bg-white px-4 pt-4 pb-4 sm:px-5 sm:pt-5 dark:border-gray-800 dark:bg-white/3">
    <div class="mb-3 flex items-start justify-between gap-3">
        <div class="min-w-0 flex-1">
            <div class="flex items-center gap-2">
                <x-ui.skeleton x-show="widgetsLoading" class="h-5 w-36" />
                <h3 x-show="!widgetsLoading && attention.total > 0" x-cloak
                    class="truncate text-base font-semibold whitespace-nowrap text-gray-800 dark:text-white/90">
                    {{ __('mypolka.dashboard.overview.attention.title') }}
                </h3>
                <x-ui.badge x-show="!widgetsLoading && attention.total > 0" x-cloak color="error" size="sm" x-text="attention.total"></x-ui.badge>
                <h3 x-show="!widgetsLoading && attention.total === 0" x-cloak
                    class="truncate text-base font-semibold whitespace-nowrap text-gray-800 dark:text-white/90">
                    {{ __('mypolka.dashboard.overview.attention.all_clear') }}
                </h3>
            </div>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                {{ __('mypolka.dashboard.overview.attention.subtitle') }}
            </p>
        </div>

        <x-ui.button as="a" href="{{ route('stocks.index') }}" variant="ghost" size="xs"
            x-show="!widgetsLoading && attention.total > 0" x-cloak class="-mt-0.5 shrink-0 px-2">
            {{ __('mypolka.dashboard.overview.attention.view_stocks') }}
            <x-svg.arrow-right class="size-3.5 rtl:rotate-180" />
        </x-ui.button>
    </div>

    <div x-show="widgetsLoading" class="flex flex-1 flex-col justify-center gap-3 py-1" aria-hidden="true">
        @for ($i = 0; $i < 3; $i++)
            <div class="flex items-start gap-2.5">
                <x-ui.skeleton class="size-7 rounded-lg" />
                <div class="min-w-0 flex-1">
                    <x-ui.skeleton class="h-3.5 w-32" />
                    <x-ui.skeleton class="mt-1.5 h-3 w-full max-w-48" />
                </div>
            </div>
        @endfor
    </div>

    <div x-show="!widgetsLoading && attention.total > 0" x-cloak class="flex-1">
        <div class="divide-y divide-gray-100 dark:divide-gray-800">
            <template x-for="item in attention.items" :key="item.title">
                <div class="flex items-start gap-2.5 py-2.5 first:pt-0 last:pb-0">
                    <span class="flex size-7 shrink-0 items-center justify-center rounded-lg"
                        x-bind:class="item.severity === 'critical'
                            ? 'bg-red-50 text-error-500 dark:bg-red-500/10 dark:text-error-400'
                            : 'bg-amber-50 text-warning-500 dark:bg-amber-500/10 dark:text-warning-400'">
                        <x-svg.octagon-alert class="size-4" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="line-clamp-1 text-[13px] font-medium text-gray-800 dark:text-white/90" x-text="item.title"></p>
                        <p class="mt-0.5 line-clamp-2 text-[11px] leading-4 text-gray-500 dark:text-gray-400" x-text="item.description"></p>
                    </div>
                    <a x-bind:href="item.action_url"
                        class="shrink-0 pt-0.5 text-[11px] font-medium text-brand-500 hover:text-brand-600 dark:text-brand-400"
                        x-text="item.action_label"></a>
                </div>
            </template>
        </div>
    </div>

    <div x-show="!widgetsLoading && attention.total === 0" x-cloak class="flex flex-1 flex-col items-center justify-center py-3 text-center">
        <div class="flex size-10 items-center justify-center rounded-full bg-green-50 text-success-500 dark:bg-green-500/10 dark:text-success-500">
            <x-svg.check-circle class="size-5" />
        </div>
        <p class="mt-3 max-w-56 text-xs leading-5 text-gray-500 dark:text-gray-400">
            {{ __('mypolka.dashboard.overview.attention.all_clear_text') }}
        </p>
        <div class="mt-3 flex flex-wrap justify-center gap-2">
            <x-ui.button as="a" href="{{ route('stocks.index') }}" variant="outline" size="xs">
                {{ __('mypolka.dashboard.overview.attention.view_stocks') }}
            </x-ui.button>
            <x-ui.button as="a" href="{{ route('products.index') }}" variant="outline" size="xs">
                {{ __('mypolka.dashboard.overview.attention.view_products') }}
            </x-ui.button>
        </div>
    </div>
</div>
