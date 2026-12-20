@extends('layouts.app')

@section('content')
    <x-common.page-breadcrumb page-title="mypolka.cabinet.reports.title" />

    <div class="mb-6">
        <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">
            {{ __('mypolka.cabinet.reports.title') }}
        </h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            {{ __('mypolka.cabinet.reports.subtitle') }}
        </p>
    </div>

    <div class="space-y-6">
        <x-cabinet.reports-summary />

        <x-ui.alert class="p-4">
            <x-svg.info class="size-5 shrink-0" />
            <x-ui.alert.description>
                {{ __('mypolka.cabinet.reports.note') }}
            </x-ui.alert.description>
        </x-ui.alert>
    </div>
@endsection
