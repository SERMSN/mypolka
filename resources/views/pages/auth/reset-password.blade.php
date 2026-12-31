@extends('layouts.fullscreen-layout')

@section('content')
    <x-main.auth.shell :title="__('mypolka.auth.reset.title')" :subtitle="__('mypolka.auth.reset.subtitle')">
        <form method="POST" action="{{ route('password.store') }}" class="space-y-5">
            @csrf
            <input type="hidden" name="token" value="{{ $request->route('token') }}" />

            <x-ui.field data-invalid="{{ $errors->has('email') ? 'true' : 'false' }}" class="gap-1.5">
                <x-ui.field.label for="email">
                    {{ __('mypolka.auth.reset.email') }} <span class="text-error-500">*</span>
                </x-ui.field.label>
                <x-form.icon-input icon="envelope" id="email" name="email" type="email" value="{{ old('email', $request->query('email')) }}"
                    required readonly autocomplete="email" placeholder="{{ __('mypolka.auth.reset.emailPlaceholder') }}"
                    class="read-only:bg-gray-50 dark:read-only:bg-white/3"
                    aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}" />
                @error('email')
                    <x-ui.field.error>{{ $message }}</x-ui.field.error>
                @enderror
            </x-ui.field>

            <x-ui.field data-invalid="{{ $errors->has('password') ? 'true' : 'false' }}" class="gap-1.5">
                <x-ui.field.label for="password">
                    {{ __('mypolka.auth.reset.password') }} <span class="text-error-500">*</span>
                </x-ui.field.label>
                <x-form.icon-input icon="lock" id="password" name="password" type="password" required
                    autocomplete="new-password"
                    placeholder="{{ __('mypolka.auth.reset.passwordPlaceholder') }}"
                    aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}" />
                @error('password')
                    <x-ui.field.error>{{ $message }}</x-ui.field.error>
                @enderror
            </x-ui.field>

            <x-ui.field data-invalid="false" class="gap-1.5">
                <x-ui.field.label for="password_confirmation">
                    {{ __('mypolka.auth.reset.passwordConfirmation') }} <span class="text-error-500">*</span>
                </x-ui.field.label>
                <x-form.icon-input icon="lock" id="password_confirmation" name="password_confirmation" type="password"
                    required autocomplete="new-password"
                    placeholder="{{ __('mypolka.auth.reset.passwordConfirmationPlaceholder') }}" />
            </x-ui.field>

            <x-ui.button type="submit" size="lg" class="w-full">
                {{ __('mypolka.auth.reset.submit') }}
            </x-ui.button>
        </form>

        <p class="mt-5 text-center text-sm text-gray-600 dark:text-gray-400">
            <a href="{{ route('login') }}"
                class="font-medium text-brand-500 hover:text-brand-600 dark:text-brand-400 dark:hover:text-brand-300">
                {{ __('mypolka.auth.reset.back') }}
            </a>
        </p>
    </x-main.auth.shell>
@endsection
