@use('Illuminate\Support\Js')

<div x-data="cabinetSummary({{ Js::from([
    'endpoint' => route('api.cabinet.advertising.insights'),
    'labels' => [
        'loadError' => __('mypolka.cabinet.table.load_error'),
        'sessionExpired' => __('mypolka.cabinet.table.session_expired'),
    ],
]) }})" x-init="boot()" x-on:cabinet-filter-changed.window="onFilterChanged()"
    x-on:cabinet-data-changed.window="refresh()" class="space-y-6">
    <div x-show="error" x-cloak>
        <x-ui.alert variant="destructive" class="p-4">
            <x-svg.octagon-alert class="size-5" />
            <x-ui.alert.description>
                <span x-text="error"></span>
                <x-ui.button type="button" variant="link" size="xs" class="ms-2 align-baseline" x-on:click="retry()">
                    {{ __('mypolka.cabinet.table.retry') }}
                </x-ui.button>
            </x-ui.alert.description>
        </x-ui.alert>
    </div>

    <div x-show="!error" class="space-y-6">
        <div x-show="!loading && data.notice" x-cloak>
            <x-ui.alert variant="warning" class="p-4">
                <x-svg.alert class="size-5" />
                <x-ui.alert.description>
                    <span x-text="data.notice"></span>
                </x-ui.alert.description>
            </x-ui.alert>
        </div>

        <x-cabinet.summary-cards />

        <section class="rounded-2xl border border-gray-200 bg-white p-5 sm:p-6 dark:border-gray-800 dark:bg-white/3">
            <div class="flex flex-col gap-1">
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                    {{ __('mypolka.cabinet.advertising.top_campaigns.title') }}
                </h2>
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    {{ __('mypolka.cabinet.advertising.top_campaigns.subtitle') }}
                </p>
            </div>

            <div x-show="loading" class="mt-5 grid gap-4 md:grid-cols-3" aria-hidden="true">
                @for ($i = 0; $i < 3; $i++)
                    <div class="flex items-center gap-4 rounded-2xl border border-gray-100 p-4 dark:border-gray-800">
                        <x-ui.skeleton class="size-20 shrink-0 rounded-full" />
                        <div class="min-w-0 flex-1 space-y-2">
                            <x-ui.skeleton class="h-4 w-32" />
                            <x-ui.skeleton class="h-3 w-24" />
                            <x-ui.skeleton class="h-3 w-20" />
                        </div>
                    </div>
                @endfor
            </div>

            <div x-show="!loading" x-cloak class="mt-5">
                <p x-show="(data.top_campaigns || []).length === 0"
                    class="rounded-xl border border-dashed border-gray-200 px-4 py-8 text-center text-sm text-gray-400 dark:border-gray-800 dark:text-gray-500">
                    {{ __('mypolka.cabinet.advertising.top_campaigns.empty') }}
                </p>

                <div x-show="(data.top_campaigns || []).length > 0" class="grid gap-4 md:grid-cols-3">
                    <template x-for="campaign in (data.top_campaigns || [])" :key="campaign.id">
                        <div class="flex items-center gap-4 rounded-2xl border border-gray-100 p-4 dark:border-gray-800">
                            <div class="relative flex size-20 shrink-0 items-center justify-center rounded-full p-2">
                                <svg class="absolute inset-0 size-full -rotate-90" viewBox="0 0 80 80" aria-hidden="true">
                                    <circle cx="40" cy="40" r="36" fill="none" stroke-width="8"
                                        class="stroke-gray-200 dark:stroke-gray-700" />
                                    <circle cx="40" cy="40" r="36" fill="none" stroke-width="8" pathLength="100"
                                        stroke-dasharray="100" stroke-dashoffset="100" stroke-linecap="round"
                                        class="transition-[stroke-dashoffset] duration-700"
                                        x-bind:stroke="campaign.drr_color"
                                        x-bind:stroke-dashoffset="100 - Math.min(100, Math.max(0, Number(campaign.ring_percent) || 0))" />
                                </svg>
                                <div class="relative flex size-full flex-col items-center justify-center rounded-full bg-white dark:bg-gray-900">
                                    <span class="text-sm font-semibold tabular-nums"
                                        x-bind:class="campaign.drr_tone === 'red'
                                            ? 'text-error-600 dark:text-error-500'
                                            : (campaign.drr_tone === 'amber'
                                                ? 'text-warning-600 dark:text-warning-500'
                                                : 'text-success-600 dark:text-success-500')"
                                        x-text="campaign.drr"></span>
                                    <span class="text-[10px] font-medium tracking-wide text-gray-400 uppercase dark:text-gray-500">
                                        {{ __('mypolka.cabinet.columns.drr') }}
                                    </span>
                                </div>
                            </div>

                            <div class="min-w-0">
                                <p class="truncate text-sm font-semibold text-gray-800 dark:text-white/90"
                                    x-text="campaign.name"></p>
                                <p class="mt-1 flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                                    <span class="inline-block size-2 shrink-0 rounded-full"
                                        x-bind:class="campaign.marketplace.dot_class"></span>
                                    <span class="truncate" x-text="campaign.account_name"></span>
                                </p>
                                <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                                    {{ __('mypolka.cabinet.columns.spend') }}:
                                    <span class="font-semibold text-gray-700 tabular-nums dark:text-gray-300"
                                        x-text="campaign.spend"></span>
                                </p>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </section>
    </div>
</div>
