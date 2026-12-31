@extends('layouts.admin')

@section('page-title', __('mypolka.admin.nav.admins'))

@section('content')
    <nav class="mb-5 flex flex-wrap items-center gap-1.5 text-sm text-gray-500 dark:text-gray-400" aria-label="Breadcrumb">
        <a href="{{ route('admin.dashboard') }}" class="hover:text-gray-700 dark:hover:text-gray-300">{{ __('mypolka.admin.badge') }}</a>
        <x-svg.chevron-right class="size-4" />
        <a href="{{ route('admin.admins.index') }}" class="hover:text-gray-700 dark:hover:text-gray-300">{{ __('mypolka.admin.nav.admins') }}</a>
        <x-svg.chevron-right class="size-4" />
        <span class="font-medium text-gray-800 dark:text-white/90">{{ $admin->name }}</span>
    </nav>

    <div class="mb-6">
        <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">
            {{ __('mypolka.admin.admins.editTitle') }}: {{ $admin->name }}
        </h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('mypolka.admin.admins.editSubtitle') }}</p>
    </div>

    @include('pages.admin.admins._form', ['admin' => $admin, 'roles' => $roles])
@endsection
