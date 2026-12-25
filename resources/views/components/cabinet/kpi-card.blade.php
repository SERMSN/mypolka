@use('Illuminate\Support\Js')

@php
    $iconClasses = [
        'bar-chart' => 'bg-brand-50 text-brand-500 dark:bg-brand-500/10 dark:text-brand-400',
        'box' => 'bg-green-50 text-green-600 dark:bg-green-500/15 dark:text-green-500',
        'target' => 'bg-amber-50 text-amber-600 dark:bg-amber-500/15 dark:text-orange-400',
        'wallet' => 'bg-brand-50 text-brand-500 dark:bg-brand-500/10 dark:text-brand-400',
        'percent' => 'bg-amber-50 text-amber-600 dark:bg-amber-500/15 dark:text-orange-400',
        'megaphone' => 'bg-brand-50 text-brand-500 dark:bg-brand-500/10 dark:text-brand-400',
        'message-circle' => 'bg-sky-50 text-sky-500 dark:bg-sky-500/15 dark:text-sky-500',
        'alert-triangle' => 'bg-red-50 text-red-600 dark:bg-red-500/15 dark:text-red-500',
        'truck' => 'bg-sky-50 text-sky-500 dark:bg-sky-500/15 dark:text-sky-500',
        'star' => 'bg-amber-50 text-amber-600 dark:bg-amber-500/15 dark:text-orange-400',
        'tag' => 'bg-brand-50 text-brand-500 dark:bg-brand-500/10 dark:text-brand-400',
        'layers' => 'bg-sky-50 text-sky-500 dark:bg-sky-500/15 dark:text-sky-500',
        'trending-up' => 'bg-green-50 text-green-600 dark:bg-green-500/15 dark:text-green-500',
        'receipt' => 'bg-gray-100 text-gray-600 dark:bg-white/5 dark:text-gray-300',
        'coins' => 'bg-amber-50 text-amber-600 dark:bg-amber-500/15 dark:text-orange-400',
        'users' => 'bg-brand-50 text-brand-500 dark:bg-brand-500/10 dark:text-brand-400',
        'camera' => 'bg-amber-50 text-amber-600 dark:bg-amber-500/15 dark:text-orange-400',
        'product-cards' => 'bg-sky-50 text-sky-500 dark:bg-sky-500/15 dark:text-sky-500',
        'bell' => 'bg-amber-50 text-amber-600 dark:bg-amber-500/15 dark:text-orange-400',
        'check-circle' => 'bg-green-50 text-green-600 dark:bg-green-500/15 dark:text-green-500',
        'arrow-down' => 'bg-sky-50 text-sky-500 dark:bg-sky-500/15 dark:text-sky-500',
        'arrow-up' => 'bg-amber-50 text-amber-600 dark:bg-amber-500/15 dark:text-orange-400',
        'list' => 'bg-gray-100 text-gray-600 dark:bg-white/5 dark:text-gray-300',
        'chat' => 'bg-sky-50 text-sky-500 dark:bg-sky-500/15 dark:text-sky-500',
        'time' => 'bg-sky-50 text-sky-500 dark:bg-sky-500/15 dark:text-sky-500',
    ];
@endphp

<div class="rounded-2xl border p-4"
    x-bind:class="card.key === 'profit'
        ? 'border-brand-200 bg-brand-25/60 dark:border-brand-500/30 dark:bg-brand-500/10'
        : 'border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3'">
    <div class="flex items-start justify-between gap-3">
        <div class="flex min-w-0 items-center gap-3">
            <div class="flex size-9 shrink-0 items-center justify-center rounded-lg"
                x-bind:class="({{ Js::from($iconClasses) }})[card.icon]
                    || 'bg-brand-50 text-brand-500 dark:bg-brand-500/10 dark:text-brand-400'">
                <x-cabinet.kpi-icon />
            </div>
            <div class="min-w-0">
                <span class="block truncate text-xs text-gray-500 dark:text-gray-400" x-text="card.label"></span>
                <p class="mt-1 text-base font-bold tabular-nums"
                    x-bind:class="card.tone === 'green'
                        ? 'text-success-600 dark:text-success-500'
                        : (card.tone === 'red'
                            ? 'text-error-600 dark:text-error-500'
                            : (card.tone === 'amber'
                                ? 'text-warning-600 dark:text-warning-500'
                                : 'text-gray-800 dark:text-white/90'))"
                    x-text="card.value"></p>
            </div>
        </div>
    </div>
    <p class="mt-2 text-[11px] leading-4 text-gray-500 dark:text-gray-400" x-text="card.hint"></p>
</div>
