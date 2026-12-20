@extends('layouts.app')

@use('App\Support\Cabinet\AlertSeverity')
@use('App\Support\Cabinet\AlertType')

@section('content')
    <x-common.page-breadcrumb page-title="mypolka.cabinet.alerts.title" />

    <div class="mb-6">
        <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">
            {{ __('mypolka.cabinet.alerts.title') }}
        </h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            {{ __('mypolka.cabinet.alerts.subtitle') }}
        </p>
    </div>

    <div class="space-y-6">
        <x-cabinet.alerts-summary />

        <x-cabinet.table-shell :endpoint="route('api.cabinet.alerts')"
            :allowed-sorts="['title', 'severity', 'type', 'created_at', 'status']"
            :filter-keys="['severity', 'type', 'status']"
            :allowed-filters="[
                'severity' => AlertSeverity::values(),
                'type' => AlertType::values(),
                'status' => ['open', 'resolved'],
            ]"
            default-sort="created_at" default-dir="desc" :skeleton-columns="6"
            :empty-text="__('mypolka.cabinet.table.empty_alerts')" empty-icon="bell">
            <x-slot:filters>
                <x-ui.dropdown-menu>
                    <x-ui.dropdown-menu.trigger as-child>
                        <x-ui.button variant="outline" size="sm" class="gap-2">
                            <span x-show="filters.severity" x-cloak class="size-1.5 rounded-full bg-brand-500"></span>
                            {{ __('mypolka.fields.severity') }}
                            <x-svg.chevron-down class="size-4" />
                        </x-ui.button>
                    </x-ui.dropdown-menu.trigger>

                    <x-ui.dropdown-menu.content class="w-56 p-2">
                        <div x-on:click="setFilter('severity', '')">
                            <x-ui.dropdown-menu.item class="p-0">
                                <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                    <span class="flex-1">{{ __('mypolka.cabinet.alerts.filters.all_severities') }}</span>
                                    <x-svg.check x-show="filters.severity === ''" x-cloak class="size-4 text-brand-500 dark:text-brand-400" />
                                </span>
                            </x-ui.dropdown-menu.item>
                        </div>

                        @foreach (AlertSeverity::cases() as $severity)
                            <div x-on:click="setFilter('severity', '{{ $severity->value }}')">
                                <x-ui.dropdown-menu.item class="p-0">
                                    <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                        <span class="flex-1">{{ $severity->label() }}</span>
                                        <x-svg.check x-show="filters.severity === '{{ $severity->value }}'" x-cloak
                                            class="size-4 text-brand-500 dark:text-brand-400" />
                                    </span>
                                </x-ui.dropdown-menu.item>
                            </div>
                        @endforeach
                    </x-ui.dropdown-menu.content>
                </x-ui.dropdown-menu>

                <x-ui.dropdown-menu>
                    <x-ui.dropdown-menu.trigger as-child>
                        <x-ui.button variant="outline" size="sm" class="gap-2">
                            <span x-show="filters.type" x-cloak class="size-1.5 rounded-full bg-brand-500"></span>
                            {{ __('mypolka.fields.type') }}
                            <x-svg.chevron-down class="size-4" />
                        </x-ui.button>
                    </x-ui.dropdown-menu.trigger>

                    <x-ui.dropdown-menu.content class="w-64 p-2">
                        <div x-on:click="setFilter('type', '')">
                            <x-ui.dropdown-menu.item class="p-0">
                                <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                    <span class="flex-1">{{ __('mypolka.cabinet.alerts.filters.all_types') }}</span>
                                    <x-svg.check x-show="filters.type === ''" x-cloak class="size-4 text-brand-500 dark:text-brand-400" />
                                </span>
                            </x-ui.dropdown-menu.item>
                        </div>

                        @foreach (AlertType::cases() as $type)
                            <div x-on:click="setFilter('type', '{{ $type->value }}')">
                                <x-ui.dropdown-menu.item class="p-0">
                                    <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                        <span class="flex-1">{{ $type->label() }}</span>
                                        <x-svg.check x-show="filters.type === '{{ $type->value }}'" x-cloak
                                            class="size-4 text-brand-500 dark:text-brand-400" />
                                    </span>
                                </x-ui.dropdown-menu.item>
                            </div>
                        @endforeach
                    </x-ui.dropdown-menu.content>
                </x-ui.dropdown-menu>

                <x-ui.dropdown-menu>
                    <x-ui.dropdown-menu.trigger as-child>
                        <x-ui.button variant="outline" size="sm" class="gap-2">
                            <span x-show="filters.status" x-cloak class="size-1.5 rounded-full bg-brand-500"></span>
                            {{ __('mypolka.fields.status') }}
                            <x-svg.chevron-down class="size-4" />
                        </x-ui.button>
                    </x-ui.dropdown-menu.trigger>

                    <x-ui.dropdown-menu.content class="w-48 p-2">
                        <div x-on:click="setFilter('status', '')">
                            <x-ui.dropdown-menu.item class="p-0">
                                <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                    <span class="flex-1">{{ __('mypolka.cabinet.alerts.filters.all_statuses') }}</span>
                                    <x-svg.check x-show="filters.status === ''" x-cloak class="size-4 text-brand-500 dark:text-brand-400" />
                                </span>
                            </x-ui.dropdown-menu.item>
                        </div>

                        @foreach (['open', 'resolved'] as $status)
                            <div x-on:click="setFilter('status', '{{ $status }}')">
                                <x-ui.dropdown-menu.item class="p-0">
                                    <span class="flex w-full items-center gap-3 px-3 py-2.5">
                                        <span class="flex-1">{{ __('mypolka.cabinet.alerts.statuses.'.$status) }}</span>
                                        <x-svg.check x-show="filters.status === '{{ $status }}'" x-cloak
                                            class="size-4 text-brand-500 dark:text-brand-400" />
                                    </span>
                                </x-ui.dropdown-menu.item>
                            </div>
                        @endforeach
                    </x-ui.dropdown-menu.content>
                </x-ui.dropdown-menu>
            </x-slot:filters>

            <x-slot:head>
                <tr>
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.severity')" sort-key="severity" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.event')" sort-key="title" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.type')" sort-key="type" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.created')" sort-key="created_at" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.status')" sort-key="status" />
                    <x-cabinet.sort-th :label="__('mypolka.cabinet.columns.actions')" />
                </tr>
            </x-slot:head>

            <x-slot:rows>
                <template x-for="row in rows" :key="row.id">
                    <tr class="transition-colors hover:bg-gray-50/70 dark:hover:bg-white/[0.02]">
                        <td class="px-4 py-4">
                            <span data-slot="badge" :class="row.severity.badge_class" x-text="row.severity.label"></span>
                        </td>
                        <td class="px-4 py-4">
                            <p class="max-w-md text-sm font-medium text-gray-800 dark:text-white/90" x-text="row.title"></p>
                            <p class="mt-1 max-w-md text-xs text-gray-500 dark:text-gray-400" x-text="row.description"></p>
                        </td>
                        <td class="px-4 py-4">
                            <span data-slot="badge" :class="row.type.badge_class" x-text="row.type.label"></span>
                        </td>
                        <td class="px-4 py-4 text-sm whitespace-nowrap text-gray-500 dark:text-gray-400"
                            x-text="row.created_at_formatted"></td>
                        <td class="px-4 py-4">
                            <span data-slot="badge" :class="row.status.badge_class" x-text="row.status.label"></span>
                        </td>
                        <td class="px-4 py-4">
                            <div class="flex flex-wrap items-center gap-1">
                                <x-ui.button as="a" variant="ghost" size="xs" class="text-brand-600 dark:text-brand-400"
                                    x-bind:href="row.action_url" x-show="row.action_url">
                                    {{ __('mypolka.cabinet.alerts.actions.open') }}
                                </x-ui.button>
                                <x-ui.button type="button" variant="ghost" size="xs" class="text-brand-600 dark:text-brand-400"
                                    x-show="!row.resolved"
                                    x-on:click="$dispatch('open-alert-resolve', { alert: row })">
                                    {{ __('mypolka.cabinet.alerts.actions.resolve') }}
                                </x-ui.button>
                            </div>
                        </td>
                    </tr>
                </template>
            </x-slot:rows>
        </x-cabinet.table-shell>

        <x-cabinet.alert-resolve-dialog />
    </div>
@endsection
