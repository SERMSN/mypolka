@extends('layouts.app')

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

    <div class="space-y-6">
        <x-main.dashboard.seller.metrics :metrics="$metrics" />

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
            <div class="xl:col-span-2">
                <x-main.dashboard.seller.revenue-chart :chart="$revenueChart" />
            </div>
            <div class="xl:col-span-1">
                <x-main.dashboard.seller.marketplace-chart :chart="$marketplaceChart" />
            </div>
        </div>

        <x-main.dashboard.seller.recent-orders :orders="$recentOrders" />
    </div>
@endsection
