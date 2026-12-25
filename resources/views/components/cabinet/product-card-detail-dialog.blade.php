@use('Illuminate\Support\Js')

@php
    $dialogConfig = [
        'endpoint' => route('api.cabinet.product-cards.show', ['listing' => '__ID__']),
        'labels' => [
            'loadError' => __('mypolka.cabinet.table.load_error'),
            'sessionExpired' => __('mypolka.cabinet.table.session_expired'),
        ],
    ];
@endphp

<div x-data="productCardDetailDialog({{ Js::from($dialogConfig) }})">
    <x-ui.dialog @open-product-card-details.window="load($event.detail.id); show()">
        <x-ui.dialog.content class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
            <x-ui.dialog.header>
                <x-ui.dialog.title>{{ __('mypolka.cabinet.product_cards.modal.title') }}</x-ui.dialog.title>
                <x-ui.dialog.description>{{ __('mypolka.cabinet.product_cards.modal.subtitle') }}</x-ui.dialog.description>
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
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @for ($i = 0; $i < 4; $i++)
                        <x-ui.skeleton class="h-20 rounded-xl" />
                    @endfor
                </div>
                <x-ui.skeleton class="h-48 w-full rounded-xl" />
                <x-ui.skeleton class="h-36 w-full rounded-xl" />
            </div>

            <template x-if="card && !error">
                <div class="space-y-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="flex min-w-0 items-start gap-3">
                            <div class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-xs font-semibold text-brand-600 dark:bg-brand-500/10 dark:text-brand-400"
                                x-text="card.initials"></div>
                            <div class="min-w-0">
                                <p class="truncate text-lg font-semibold text-gray-800 dark:text-white/90" x-text="card.name"></p>
                                <p class="mt-1 flex flex-wrap items-center gap-2 text-xs text-gray-500 dark:text-gray-400">
                                    <span class="inline-flex items-center gap-1.5">
                                        <span class="inline-block size-2 rounded-full" x-bind:class="card.marketplace.dot_class"></span>
                                        <span x-text="card.marketplace.short_label"></span>
                                    </span>
                                    <span class="text-gray-300 dark:text-gray-600">·</span>
                                    <span x-text="card.store"></span>
                                    <span class="text-gray-300 dark:text-gray-600">·</span>
                                    <span x-text="'SKU ' + card.sku"></span>
                                </p>
                            </div>
                        </div>
                        <span data-slot="badge" :class="card.quality.status.badge_class" x-text="card.quality.status.label"></span>
                    </div>

                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <div class="rounded-xl border border-gray-100 p-3 dark:border-gray-800">
                            <p class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.product_cards.modal.completeness') }}</p>
                            <p class="mt-1 text-lg font-semibold text-gray-800 tabular-nums dark:text-white/90"
                                x-text="card.quality.percent_formatted"></p>
                        </div>
                        <div class="rounded-xl border border-gray-100 p-3 dark:border-gray-800">
                            <p class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.product_cards.modal.content_rating') }}</p>
                            <p class="mt-1 text-lg font-semibold text-gray-800 tabular-nums dark:text-white/90"
                                x-text="card.quality.rating_formatted"></p>
                        </div>
                        <div class="rounded-xl border border-gray-100 p-3 dark:border-gray-800">
                            <p class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.product_cards.modal.marketplace_score') }}</p>
                            <p class="mt-1 text-lg font-semibold text-gray-800 tabular-nums dark:text-white/90"
                                x-text="card.quality.score > 0 ? card.quality.score + ' / 100' : '—'"></p>
                        </div>
                        <div class="rounded-xl border border-gray-100 p-3 dark:border-gray-800">
                            <p class="text-xs text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.product_cards.modal.issues') }}</p>
                            <p class="mt-1 text-lg font-semibold text-gray-800 tabular-nums dark:text-white/90"
                                x-text="(card.quality.checks || []).filter(check => !check.ok).length"></p>
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="rounded-xl border border-gray-100 p-4 dark:border-gray-800">
                            <p class="text-sm font-semibold text-gray-800 dark:text-white/90">
                                {{ __('mypolka.cabinet.product_cards.modal.checklist') }}
                            </p>
                            <div class="mt-3 divide-y divide-gray-100 dark:divide-gray-800">
                                <template x-for="check in card.quality.checks" :key="check.key">
                                    <div class="flex items-center justify-between gap-3 py-2 text-sm">
                                        <span class="flex items-center gap-2 text-gray-600 dark:text-gray-300">
                                            <span class="flex size-5 shrink-0 items-center justify-center rounded-full text-[11px] font-semibold"
                                                x-bind:class="check.ok
                                                    ? 'bg-success-50 text-success-600 dark:bg-success-500/15 dark:text-success-500'
                                                    : 'bg-error-50 text-error-600 dark:bg-error-500/15 dark:text-error-500'"
                                                x-text="check.ok ? '✓' : '✕'"></span>
                                            <span x-text="check.label"></span>
                                        </span>
                                        <span class="shrink-0 text-xs"
                                            x-bind:class="check.ok ? 'text-success-600 dark:text-success-500' : 'text-gray-400 dark:text-gray-500'"
                                            x-text="check.ok ? @js(__('mypolka.cabinet.product_cards.modal.filled')) : @js(__('mypolka.cabinet.product_cards.modal.missing'))"></span>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <div class="space-y-4">
                            <div class="rounded-xl border border-gray-100 p-4 dark:border-gray-800">
                                <p class="text-sm font-semibold text-gray-800 dark:text-white/90">
                                    {{ __('mypolka.cabinet.product_cards.modal.hints_title') }}
                                </p>
                                <ul x-show="(card.quality.hints || []).length > 0" class="mt-3 space-y-2">
                                    <template x-for="(hint, index) in card.quality.hints" :key="'hint-' + index">
                                        <li class="flex items-start gap-2 text-xs leading-5 text-warning-700 dark:text-warning-500">
                                            <span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-warning-500"></span>
                                            <span x-text="hint"></span>
                                        </li>
                                    </template>
                                </ul>
                                <p x-show="(card.quality.hints || []).length === 0"
                                    class="mt-3 rounded-lg border border-dashed border-success-200 px-3 py-4 text-center text-xs text-success-600 dark:border-success-500/30 dark:text-success-500">
                                    {{ __('mypolka.cabinet.product_cards.modal.hints_empty') }}
                                </p>
                            </div>

                            <div class="rounded-xl border border-gray-100 p-4 dark:border-gray-800">
                                <p class="text-sm font-semibold text-gray-800 dark:text-white/90">
                                    {{ __('mypolka.cabinet.product_cards.modal.content') }}
                                </p>
                                <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-3 text-xs">
                                    <div>
                                        <dt class="text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.product_cards.modal.brand') }}</dt>
                                        <dd class="mt-1 font-medium text-gray-700 dark:text-gray-200" x-text="card.content.brand"></dd>
                                    </div>
                                    <div>
                                        <dt class="text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.product_cards.modal.photos') }}</dt>
                                        <dd class="mt-1 font-medium text-gray-700 tabular-nums dark:text-gray-200" x-text="card.content.photo_count"></dd>
                                    </div>
                                    <div>
                                        <dt class="text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.product_cards.modal.video') }}</dt>
                                        <dd class="mt-1 font-medium text-gray-700 tabular-nums dark:text-gray-200" x-text="card.content.video_count"></dd>
                                    </div>
                                    <div>
                                        <dt class="text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.product_cards.modal.description_length') }}</dt>
                                        <dd class="mt-1 font-medium text-gray-700 tabular-nums dark:text-gray-200"
                                            x-text="card.content.description_length + ' ' + @js(__('mypolka.cabinet.product_cards.chars'))"></dd>
                                    </div>
                                    <div>
                                        <dt class="text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.product_cards.modal.characteristics') }}</dt>
                                        <dd class="mt-1 font-medium text-gray-700 tabular-nums dark:text-gray-200" x-text="card.content.characteristics_count"></dd>
                                    </div>
                                    <div x-show="card.content.supports_seo">
                                        <dt class="text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.product_cards.modal.seo') }}</dt>
                                        <dd class="mt-1 font-medium text-gray-700 dark:text-gray-200"
                                            x-text="(card.content.has_seo_title ? '✓' : '—') + ' / ' + (card.content.has_seo_description ? '✓' : '—')"></dd>
                                    </div>
                                    <div x-show="card.content.supports_content_rating">
                                        <dt class="text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.product_cards.modal.content_rating_ozon') }}</dt>
                                        <dd class="mt-1 font-medium text-gray-700 dark:text-gray-200"
                                            x-text="card.content.content_rating_formatted"></dd>
                                    </div>
                                    <div>
                                        <dt class="text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.product_cards.modal.barcode') }}</dt>
                                        <dd class="mt-1 font-medium text-gray-700 dark:text-gray-200"
                                            x-text="card.content.has_barcode ? @js(__('mypolka.cabinet.product_cards.modal.yes')) : @js(__('mypolka.cabinet.product_cards.modal.no'))"></dd>
                                    </div>
                                    <div>
                                        <dt class="text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.product_cards.modal.price') }}</dt>
                                        <dd class="mt-1 font-medium text-gray-700 tabular-nums dark:text-gray-200" x-text="card.content.price"></dd>
                                    </div>
                                    <div>
                                        <dt class="text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.product_cards.modal.cost') }}</dt>
                                        <dd class="mt-1 font-medium text-gray-700 tabular-nums dark:text-gray-200" x-text="card.content.cost"></dd>
                                    </div>
                                    <div>
                                        <dt class="text-gray-400 dark:text-gray-500">{{ __('mypolka.cabinet.product_cards.modal.stock') }}</dt>
                                        <dd class="mt-1 font-medium text-gray-700 tabular-nums dark:text-gray-200" x-text="card.content.stock"></dd>
                                    </div>
                                </dl>
                            </div>
                        </div>
                    </div>
                </div>
            </template>
        </x-ui.dialog.content>
    </x-ui.dialog>
</div>
