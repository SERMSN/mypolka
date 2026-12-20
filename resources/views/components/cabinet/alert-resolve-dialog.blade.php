@use('Illuminate\Support\Js')

@php
    $dialogConfig = [
        'endpoint' => route('api.cabinet.alerts.resolve', ['alert' => '__ID__']),
        'labels' => [
            'loadError' => __('mypolka.cabinet.table.load_error'),
            'sessionExpired' => __('mypolka.cabinet.table.session_expired'),
            'saveError' => __('mypolka.cabinet.alerts.resolve.error'),
        ],
    ];
@endphp

<div x-data="alertResolveDialog({{ Js::from($dialogConfig) }})">
    <x-ui.dialog @open-alert-resolve.window="prepare($event.detail.alert); show()"
        @alert-resolved.window="close()">
        <x-ui.dialog.content class="sm:max-w-lg">
            <x-ui.dialog.header>
                <x-ui.dialog.title>{{ __('mypolka.cabinet.alerts.resolve.title') }}</x-ui.dialog.title>
                <x-ui.dialog.description>{{ __('mypolka.cabinet.alerts.resolve.subtitle') }}</x-ui.dialog.description>
            </x-ui.dialog.header>

            <form x-on:submit.prevent="submit()" class="space-y-4">
                <div x-show="alert" class="rounded-xl border border-gray-100 p-4 dark:border-gray-800">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center rounded-lg px-2 py-0.5 text-xs font-medium"
                            x-bind:class="alert?.severity.badge_class" x-text="alert?.severity.label"></span>
                        <span class="inline-flex items-center rounded-lg px-2 py-0.5 text-xs font-medium"
                            x-bind:class="alert?.type.badge_class" x-text="alert?.type.label"></span>
                        <span class="text-xs text-gray-400 dark:text-gray-500" x-text="alert?.created_at_formatted"></span>
                    </div>
                    <p class="mt-3 text-sm font-semibold text-gray-800 dark:text-white/90" x-text="alert?.title"></p>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400" x-text="alert?.description"></p>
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
                        <span x-show="!saving">{{ __('mypolka.cabinet.alerts.resolve.confirm') }}</span>
                        <span x-show="saving">{{ __('mypolka.cabinet.alerts.resolve.resolving') }}</span>
                    </x-ui.button>
                </x-ui.dialog.footer>
            </form>
        </x-ui.dialog.content>
    </x-ui.dialog>
</div>
