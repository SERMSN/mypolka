<div class="flex h-full flex-col rounded-2xl border border-gray-200 bg-white px-5 pt-5 pb-5 sm:px-6 sm:pt-6 dark:border-gray-800 dark:bg-white/3">
    <div class="mb-4 flex items-start justify-between gap-3">
        <h3 class="text-lg font-semibold text-gray-800 dark:text-white/90">
            {{ __('mypolka.dashboard.overview.goal.title') }}
        </h3>
        <span x-show="!loading" x-cloak class="pt-1 text-xs text-gray-500 dark:text-gray-400" x-text="goal.month"></span>
    </div>

    <div x-show="loading" class="flex-1 space-y-4 py-2" aria-hidden="true">
        <x-ui.skeleton class="h-6 w-40" />
        <x-ui.skeleton class="h-2 w-full rounded-full" />
        <x-ui.skeleton class="h-3 w-48" />
    </div>

    <div x-show="!loading && !goal.has_goal" x-cloak class="flex flex-1 items-center justify-center py-6 text-center text-sm text-gray-500 dark:text-gray-400">
        {{ __('mypolka.dashboard.overview.goal.empty') }}
    </div>

    <div x-show="!loading && goal.has_goal" x-cloak class="flex flex-1 flex-col justify-center py-1">
        <div class="flex flex-wrap items-baseline gap-x-1.5 gap-y-1">
            <span class="text-lg font-semibold tabular-nums text-gray-800 dark:text-white/90" x-text="goal.revenue"></span>
            <span class="text-sm text-gray-400">{{ __('mypolka.dashboard.overview.goal.of') }}</span>
            <span class="text-sm font-medium tabular-nums text-gray-500 dark:text-gray-400" x-text="goal.target"></span>
        </div>

        <div class="mt-4 h-2 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800"
            role="progressbar" aria-valuemin="0" aria-valuemax="100" x-bind:aria-valuenow="goal.percent">
            <div class="h-full rounded-full bg-brand-500 transition-all duration-300"
                x-bind:style="{ width: Math.min(100, Math.max(0, goal.percent)) + '%' }"></div>
        </div>

        <div class="mt-4 flex flex-wrap items-center justify-between gap-2 text-xs">
            <span class="font-medium text-gray-600 dark:text-gray-300" x-text="goal.percent_formatted"></span>
            <span class="text-gray-500 dark:text-gray-400">
                {{ __('mypolka.dashboard.overview.goal.remaining') }}:
                <span class="font-medium tabular-nums text-gray-700 dark:text-gray-300" x-text="goal.remaining"></span>
            </span>
        </div>
    </div>

    <div x-show="!loading" x-cloak class="mt-4 border-t border-gray-100 pt-3 dark:border-gray-800">
        <a href="{{ $store->isAggregate() ? route('stores.index') : route('stores.edit', $store) }}#monthly_goal"
            class="text-xs font-medium text-brand-600 transition-colors hover:text-brand-700 dark:text-brand-400 dark:hover:text-brand-300">
            {{ __('mypolka.dashboard.overview.goal.configure') }}
        </a>
    </div>
</div>
