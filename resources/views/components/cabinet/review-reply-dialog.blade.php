@use('Illuminate\Support\Js')

@php
    $dialogConfig = [
        'endpoint' => route('api.cabinet.reviews.reply', ['review' => '__ID__']),
        'labels' => [
            'loadError' => __('mypolka.cabinet.table.load_error'),
            'sessionExpired' => __('mypolka.cabinet.table.session_expired'),
            'saveError' => __('mypolka.cabinet.reviews.reply.error'),
        ],
    ];
@endphp

<div x-data="reviewReplyDialog({{ Js::from($dialogConfig) }})">
    <x-ui.dialog @open-review-reply.window="prepare($event.detail.review); show()"
        @review-saved.window="close()">
        <x-ui.dialog.content class="max-h-[90vh] overflow-y-auto sm:max-w-xl">
            <x-ui.dialog.header>
                <x-ui.dialog.title>{{ __('mypolka.cabinet.reviews.reply.title') }}</x-ui.dialog.title>
                <x-ui.dialog.description>{{ __('mypolka.cabinet.reviews.reply.subtitle') }}</x-ui.dialog.description>
            </x-ui.dialog.header>

            <form x-on:submit.prevent="submit()" class="space-y-4">
                <div x-show="review" class="space-y-4">
                    <div class="flex items-start gap-3">
                        <span class="mt-0.5 inline-block size-2.5 shrink-0 rounded-full"
                            x-bind:class="review?.marketplace.dot_class"></span>
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-gray-800 dark:text-white/90" x-text="review?.name"></p>
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                <span x-text="review?.author"></span>
                                <span x-text="' · ' + (review?.store ?? '')"></span>
                            </p>
                        </div>
                    </div>

                    <div class="rounded-xl border border-gray-100 p-4 dark:border-gray-800">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="inline-flex items-center rounded-lg px-2 py-0.5 text-xs font-medium"
                                x-bind:class="review?.rating.badge_class" x-text="review?.rating.stars"></span>
                            <span class="text-xs text-gray-400 dark:text-gray-500" x-text="review?.published_formatted"></span>
                        </div>
                        <p class="mt-3 text-sm leading-6 text-gray-600 dark:text-gray-300" x-text="review?.text"></p>
                    </div>

                    <div>
                        <label for="review-reply-answer" class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                            {{ __('mypolka.cabinet.reviews.reply.answer') }}
                        </label>
                        <textarea id="review-reply-answer" x-model="answer" rows="5" maxlength="1000" required
                            placeholder="{{ __('mypolka.cabinet.reviews.reply.placeholder') }}"
                            class="w-full rounded-lg border border-gray-300 bg-white px-4 py-3 text-sm text-gray-700 placeholder:text-gray-400 focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:placeholder:text-gray-500"></textarea>
                    </div>
                </div>

                <div x-show="error" x-cloak>
                    <x-ui.alert variant="destructive" class="p-4">
                        <x-svg.octagon-alert class="size-5" />
                        <x-ui.alert.description>
                            <span x-text="error"></span>
                        </x-ui.alert.description>
                    </x-ui.alert>
                </div>

                <x-ui.dialog.footer>
                    <x-ui.dialog.close as-child>
                        <x-ui.button type="button" variant="outline">{{ __('mypolka.common.cancel') }}</x-ui.button>
                    </x-ui.dialog.close>
                    <x-ui.button type="submit" x-bind:disabled="saving">
                        <span x-show="saving" class="inline-block size-4 animate-spin rounded-full border-2 border-white/40 border-t-white"
                            aria-hidden="true"></span>
                        <span x-show="!saving">{{ __('mypolka.cabinet.reviews.reply.submit') }}</span>
                        <span x-show="saving">{{ __('mypolka.cabinet.reviews.reply.saving') }}</span>
                    </x-ui.button>
                </x-ui.dialog.footer>
            </form>
        </x-ui.dialog.content>
    </x-ui.dialog>
</div>
