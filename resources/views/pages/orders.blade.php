@extends('layouts.app')

@section('content')
    <x-common.page-breadcrumb page-title="mypolka.orders.title" />

    <div class="mb-6">
        <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">
            {{ __('mypolka.orders.title') }}
        </h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            {{ __('mypolka.orders.subtitle') }}
        </p>
    </div>

    <div class="space-y-6">
        <x-cabinet.orders-summary />

        <x-main.dashboard.seller.orders-table :show-heading="false" />
    </div>
@endsection
