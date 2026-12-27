@use('Illuminate\Support\Js')

<div x-data="cabinetSummary({{ Js::from([
    'endpoint' => route('api.cabinet.reviews.insights'),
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
        <div x-show="!loading && data.unavailable" x-cloak>
            <x-ui.alert variant="warning" class="p-4">
                <x-svg.alert class="size-5" />
                <x-ui.alert.description>
                    <span x-text="data.unavailable_message || $el.dataset.fallback"
                        data-fallback="{{ __('mypolka.cabinet.reviews.availability.unavailable') }}"></span>
                </x-ui.alert.description>
            </x-ui.alert>
        </div>

        <x-cabinet.summary-cards />

        <section class="rounded-2xl border border-gray-200 bg-white p-5 sm:p-6 dark:border-gray-800 dark:bg-white/3">
            <div class="flex flex-col gap-1">
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">
                    {{ __('mypolka.cabinet.reviews.distribution.title') }}
                </h2>
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    {{ __('mypolka.cabinet.reviews.distribution.subtitle') }}
                </p>
            </div>

            <div x-show="loading" class="mt-5" aria-hidden="true">
                <x-ui.skeleton class="h-2.5 w-full rounded-full" />
                <div class="mt-5 grid grid-cols-2 gap-4 sm:grid-cols-5">
                    @for ($i = 0; $i < 5; $i++)
                        <div class="space-y-2">
                            <x-ui.skeleton class="h-3 w-12" />
                            <x-ui.skeleton class="h-3 w-16" />
                        </div>
                    @endfor
                </div>
            </div>

            <div x-show="!loading" x-cloak class="mt-5">
                <p x-show="(data.distribution || []).length === 0"
                    class="rounded-xl border border-dashed border-gray-200 px-4 py-8 text-center text-sm text-gray-400 dark:border-gray-800 dark:text-gray-500">
                    {{ __('mypolka.cabinet.insights.no_data') }}
                </p>

                <div x-show="(data.distribution || []).length > 0">
                    <div class="flex h-2.5 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
                        <template x-for="segment in (data.distribution || [])" :key="segment.rating">
                            <div x-show="segment.percent > 0"
                                x-bind:style="'width: ' + segment.percent + '%; background-color: ' + segment.color"
                                class="h-full"></div>
                        </template>
                    </div>

                    <div class="mt-5 grid grid-cols-2 gap-4 sm:grid-cols-5">
                        <template x-for="segment in (data.distribution || [])" :key="segment.rating">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="inline-block size-2 shrink-0 rounded-full"
                                        x-bind:style="'background-color: ' + segment.color"></span>
                                    <span class="text-sm font-medium text-gray-700 dark:text-gray-300"
                                        x-text="segment.rating + '★'"></span>
                                </div>
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                    <span x-text="segment.count_formatted"></span>
                                    <span class="text-gray-400 dark:text-gray-500" x-text="' · ' + segment.percent_formatted"></span>
                                </p>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </section>
    </div>
</div>
