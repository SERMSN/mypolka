@extends('layouts.app')

@use('Illuminate\Support\Js')

@section('content')
    <x-common.page-breadcrumb page-title="mypolka.dashboard.title" />

    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">
                {{ __('mypolka.dashboard.greeting', ['name' => auth()->user()->name]) }}
            </h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                {{ $seller->store_name }} &middot; {{ __('mypolka.dashboard.subtitle') }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <x-ui.badge color="gray" variant="light">{{ __('mypolka.dashboard.demoBadge') }}</x-ui.badge>
            <x-ui.button as="a" href="{{ route('profile.edit') }}" variant="outline" size="sm">
                <x-svg.pencil class="size-4" />
                {{ __('mypolka.dashboard.editProfile') }}
            </x-ui.button>
        </div>
    </div>

    <div
        x-data="cabinetOverview({{ Js::from([
            'endpoint' => route('api.cabinet.overview'),
            'labels' => [
                'loadError' => __('mypolka.dashboard.overview.loadError'),
                'sessionExpired' => __('mypolka.dashboard.overview.sessionExpired'),
            ],
        ]) }})"
        x-init="boot()"
        x-on:cabinet-filter-changed.window="onFilterChanged()">
        <span class="sr-only" role="status" x-show="loading" x-cloak>
            {{ __('mypolka.dashboard.overview.loading') }}
        </span>

        <div x-show="error" x-cloak class="mb-4">
            <x-ui.alert variant="destructive" class="p-4">
                <x-svg.octagon-alert class="size-5" />
                <x-ui.alert.description>
                    <span x-text="error"></span>
                    <x-ui.button type="button" variant="link" size="xs" class="ms-2 align-baseline" x-on:click="retry()">
                        {{ __('mypolka.dashboard.overview.retry') }}
                    </x-ui.button>
                </x-ui.alert.description>
            </x-ui.alert>
        </div>

        <div x-show="!error" class="space-y-6">
            <x-main.dashboard.seller.metrics />

            <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
                <div class="xl:col-span-2">
                    <x-main.dashboard.seller.revenue-chart />
                </div>
                <div class="xl:col-span-1">
                    <x-main.dashboard.seller.attention />
                </div>
            </div>

            <div class="grid grid-cols-1 gap-6 md:grid-cols-2 xl:grid-cols-3">
                <x-main.dashboard.seller.channels />
                <x-main.dashboard.seller.ads />
                <x-main.dashboard.seller.stocks />
            </div>

            <div class="grid grid-cols-1 gap-6 md:grid-cols-2 xl:grid-cols-3">
                <x-main.dashboard.seller.goal />
                <x-main.dashboard.seller.abc />
                <x-main.dashboard.seller.change-feed />
            </div>

            <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
                <div class="xl:col-span-2">
                    <x-main.dashboard.seller.top-products />
                </div>
                <div class="xl:col-span-1">
                    <x-main.dashboard.seller.revenue-structure />
                </div>
            </div>

            <x-main.dashboard.seller.stores />
        </div>
    </div>
@endsection
