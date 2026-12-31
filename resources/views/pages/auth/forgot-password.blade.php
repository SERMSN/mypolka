@extends('layouts.fullscreen-layout')

@section('content')
    <x-main.auth.shell :title="__('mypolka.auth.forgot.title')" :subtitle="__('mypolka.auth.forgot.subtitle')">
        @if (session('status'))
            <x-ui.alert variant="success" class="mb-5 p-4">
                <x-svg.check-circle class="size-5" />
                <x-ui.alert.description>{{ session('status') }}</x-ui.alert.description>
            </x-ui.alert>
        @endif

        <form method="POST" action="{{ route('password.email') }}" class="space-y-5">
            @csrf

            <x-ui.field data-invalid="{{ $errors->has('email') ? 'true' : 'false' }}" class="gap-1.5">
                <x-ui.field.label for="email">
                    {{ __('mypolka.auth.forgot.email') }} <span class="text-error-500">*</span>
                </x-ui.field.label>
                <x-form.icon-input icon="envelope" id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                    autocomplete="email" placeholder="{{ __('mypolka.auth.forgot.emailPlaceholder') }}"
                    aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}" />
                @error('email')
                    <x-ui.field.error>{{ $message }}</x-ui.field.error>
                @enderror
            </x-ui.field>

            <x-ui.button type="submit" size="lg" class="w-full">
                {{ __('mypolka.auth.forgot.submit') }}
            </x-ui.button>
        </form>

        <p class="mt-5 text-center text-sm text-gray-600 dark:text-gray-400">
            <a href="{{ route('login') }}"
                class="font-medium text-brand-500 hover:text-brand-600 dark:text-brand-400 dark:hover:text-brand-300">
                {{ __('mypolka.auth.forgot.back') }}
            </a>
        </p>
    </x-main.auth.shell>
@endsection
