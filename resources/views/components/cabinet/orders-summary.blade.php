@use('Illuminate\Support\Js')

<div x-data="cabinetSummary({{ Js::from([
    'endpoint' => route('api.orders.insights'),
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

    <div x-show="!error">
        <x-cabinet.summary-cards />
    </div>
</div>
