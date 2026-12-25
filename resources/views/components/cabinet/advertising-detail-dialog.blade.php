@use('Illuminate\Support\Js')

@php
    $dialogConfig = [
        'endpoint' => route('api.cabinet.advertising.show', ['campaign' => '__ID__']),
        'labels' => [
            'loadError' => __('mypolka.cabinet.table.load_error'),
            'sessionExpired' => __('mypolka.cabinet.table.session_expired'),
        ],
    ];
@endphp

<div x-data="advertisingDetailDialog({{ Js::from($dialogConfig) }})">
    <x-ui.dialog @open-campaign-details.window="load($event.detail.id); show()">
        <x-ui.dialog.content class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
            <x-ui.dialog.header>
                <x-ui.dialog.title>{{ __('mypolka.cabinet.advertising.modal.title') }}</x-ui.dialog.title>
                <x-ui.dialog.description>{{ __('mypolka.cabinet.advertising.modal.subtitle') }}</x-ui.dialog.description>
            </x-ui.dialog.header>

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

            <div x-show="loading" class="space-y-4" aria-hidden="true">
                <div class="flex items-center gap-3">
                    <x-ui.skeleton class="size-11 rounded-xl" />
                    <div class="space-y-2">
                        <x-ui.skeleton class="h-4 w-48" />
                        <x-ui.skeleton class="h-3 w-32" />
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    @for ($i = 0; $i < 6; $i++)
                        <x-ui.skeleton class="h-16 rounded-xl" />
                    @endfor
                </div>
                <x-ui.skeleton class="h-28 w-full rounded-xl" />
                <x-ui.skeleton class="h-28 w-full rounded-xl" />
            </div>

            <template x-if="campaign && !error">
                <div class="space-y-5">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center rounded-lg px-2 py-0.5 text-xs font-medium"
                        x-bind:class="campaign.status.badge_class" x-text="campaign.status.label"></span>
                    <span class="text-xs text-gray-400 dark:text-gray-500" x-text="campaign.type.label"></span>
                </div>

                <div class="flex items-start gap-3">
                    <span class="mt-0.5 inline-block size-2.5 shrink-0 rounded-full"
                        x-bind:class="campaign.marketplace.dot_class"></span>
                    <div class="min-w-0">
                        <p class="text-base font-semibold text-gray-800 dark:text-white/90" x-text="campaign.name"></p>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400" x-text="campaign.account_name"></p>
                    </div>
                </div>

                <dl class="grid grid-cols-2 gap-x-4 gap-y-3 rounded-xl border border-gray-100 p-4 text-sm sm:grid-cols-3 dark:border-gray-800">
                    <div>
                        <dt class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.advertising.modal.budget') }}</dt>
                        <dd class="mt-1 font-semibold text-gray-700 tabular-nums dark:text-gray-300"
                            x-text="campaign.daily_budget"></dd>
                    </div>
                    <div x-show="campaign.budget">
                        <dt class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.advertising.modal.budget_total') }}</dt>
                        <dd class="mt-1 font-semibold text-gray-700 tabular-nums dark:text-gray-300"
                            x-text="campaign.budget"></dd>
                    </div>
                    <div x-show="campaign.payment_type">
                        <dt class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.advertising.modal.payment_type') }}</dt>
                        <dd class="mt-1 font-semibold text-gray-700 dark:text-gray-300" x-text="campaign.payment_type"></dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.fields.type') }}</dt>
                        <dd class="mt-1 font-semibold text-gray-700 dark:text-gray-300" x-text="campaign.type.label"></dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.fields.period') }}</dt>
                        <dd class="mt-1 font-semibold text-gray-700 dark:text-gray-300" x-text="campaign.period_label"></dd>
                    </div>
                </dl>

                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    <div class="rounded-xl border border-gray-100 p-3 dark:border-gray-800">
                        <p class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.columns.spend') }}</p>
                        <p class="mt-1 text-sm font-semibold text-gray-800 tabular-nums dark:text-white/90"
                            x-text="campaign.spend"></p>
                    </div>
                    <div class="rounded-xl border border-gray-100 p-3 dark:border-gray-800">
                        <p class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.advertising.cards.revenue') }}</p>
                        <p class="mt-1 text-sm font-semibold text-gray-800 tabular-nums dark:text-white/90"
                            x-text="campaign.revenue"></p>
                    </div>
                    <div class="rounded-xl border border-gray-100 p-3 dark:border-gray-800">
                        <p class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.columns.drr') }}</p>
                        <p class="mt-1 text-sm font-semibold tabular-nums"
                            x-bind:class="campaign.drr_tone === 'red'
                                ? 'text-error-600 dark:text-error-500'
                                : (campaign.drr_tone === 'amber'
                                    ? 'text-warning-600 dark:text-warning-500'
                                    : 'text-success-600 dark:text-success-500')"
                            x-text="campaign.drr"></p>
                    </div>
                    <div class="rounded-xl border border-gray-100 p-3 dark:border-gray-800">
                        <p class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.columns.orders') }}</p>
                        <p class="mt-1 text-sm font-semibold text-gray-800 tabular-nums dark:text-white/90"
                            x-text="campaign.orders"></p>
                    </div>
                    <div class="rounded-xl border border-gray-100 p-3 dark:border-gray-800">
                        <p class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.columns.ctr') }}</p>
                        <p class="mt-1 text-sm font-semibold text-gray-800 tabular-nums dark:text-white/90"
                            x-text="campaign.ctr"></p>
                    </div>
                    <div class="rounded-xl border border-gray-100 p-3 dark:border-gray-800">
                        <p class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.columns.cpc') }}</p>
                        <p class="mt-1 text-sm font-semibold text-gray-800 tabular-nums dark:text-white/90"
                            x-text="campaign.cpc"></p>
                    </div>
                </div>

                <div class="rounded-xl border border-gray-100 p-4 dark:border-gray-800">
                    <p class="text-sm font-medium text-gray-700 dark:text-gray-300">
                        {{ __('mypolka.cabinet.advertising.modal.spend_chart') }}
                    </p>
                    <svg viewBox="0 0 520 110" class="mt-3 h-28 w-full text-brand-500" aria-hidden="true">
                        <path x-bind:d="campaign.chart.spend.area" fill="currentColor" fill-opacity="0.12"></path>
                        <path x-bind:d="campaign.chart.spend.line" fill="none" stroke="currentColor" stroke-width="2"
                            vector-effect="non-scaling-stroke"></path>
                    </svg>
                </div>

                <div class="rounded-xl border border-gray-100 p-4 dark:border-gray-800">
                    <p class="text-sm font-medium text-gray-700 dark:text-gray-300">
                        {{ __('mypolka.cabinet.advertising.modal.revenue_chart') }}
                    </p>
                    <svg viewBox="0 0 520 110" class="mt-3 h-28 w-full text-success-500" aria-hidden="true">
                        <path x-bind:d="campaign.chart.revenue.area" fill="currentColor" fill-opacity="0.12"></path>
                        <path x-bind:d="campaign.chart.revenue.line" fill="none" stroke="currentColor" stroke-width="2"
                            vector-effect="non-scaling-stroke"></path>
                    </svg>
                </div>
                </div>
            </template>
        </x-ui.dialog.content>
    </x-ui.dialog>
</div>
