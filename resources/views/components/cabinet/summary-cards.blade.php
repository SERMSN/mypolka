@props(['skeletonCount' => 4])

<div x-show="loading" class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-hidden="true">
    @for ($i = 0; $i < $skeletonCount; $i++)
        <div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3">
            <x-ui.skeleton class="h-3 w-24" />
            <x-ui.skeleton class="mt-4 h-7 w-28" />
            <x-ui.skeleton class="mt-4 h-3 w-32" />
        </div>
    @endfor
</div>

<div x-show="!loading" x-cloak class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <template x-for="card in cards" :key="card.key">
        <div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3">
            <p class="text-[11px] font-medium tracking-wide text-gray-500 uppercase dark:text-gray-400" x-text="card.label"></p>
            <p class="mt-3 text-2xl font-semibold tabular-nums"
                x-bind:class="card.tone === 'green'
                    ? 'text-success-600 dark:text-success-500'
                    : (card.tone === 'red'
                        ? 'text-error-600 dark:text-error-500'
                        : (card.tone === 'amber'
                            ? 'text-warning-600 dark:text-warning-500'
                            : 'text-gray-800 dark:text-white/90'))"
                x-text="card.value"></p>
            <p class="mt-1 text-xs text-gray-400 dark:text-gray-500" x-text="card.hint"></p>
        </div>
    </template>
</div>
