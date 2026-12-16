<div class="flex h-full flex-col rounded-2xl border border-gray-200 bg-white px-5 pt-5 pb-5 sm:px-6 sm:pt-6 dark:border-gray-800 dark:bg-white/3">
    <div class="mb-4">
        <div class="flex items-baseline justify-between gap-3">
            <h3 class="text-lg font-semibold text-gray-800 dark:text-white/90">
                {{ __('mypolka.dashboard.overview.feed.title') }}
            </h3>
            <span class="text-xs text-gray-500 dark:text-gray-400">
                {{ __('mypolka.dashboard.overview.feed.subtitle') }}
            </span>
        </div>
    </div>

    <div x-show="loading" class="flex-1 space-y-4 py-2" aria-hidden="true">
        @for ($i = 0; $i < 4; $i++)
            <div class="flex items-center justify-between gap-3">
                <div class="flex-1">
                    <x-ui.skeleton class="h-3 w-24" />
                    <x-ui.skeleton class="mt-2 h-3 w-32" />
                </div>
                <x-ui.skeleton class="h-3 w-14" />
            </div>
        @endfor
    </div>

    <div x-show="!loading" x-cloak class="flex-1">
        <div class="divide-y divide-gray-100 dark:divide-gray-800">
            <template x-for="item in changeFeed" :key="item.title">
                <div class="flex items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-800 dark:text-white/90" x-text="item.title"></p>
                        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400" x-text="item.hint"></p>
                    </div>
                    <span class="shrink-0 text-sm font-semibold tabular-nums"
                        x-bind:class="item.tone === 'green'
                            ? 'text-success-600 dark:text-success-500'
                            : 'text-error-600 dark:text-error-500'"
                        x-text="item.delta"></span>
                </div>
            </template>
        </div>
    </div>
</div>
