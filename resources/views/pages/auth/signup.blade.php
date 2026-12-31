@extends('layouts.fullscreen-layout')

@section('content')
    <x-main.auth.shell :title="__('mypolka.auth.signup.title')" :subtitle="__('mypolka.auth.signup.subtitle')">
        <form method="POST" action="{{ route('register.store') }}" class="space-y-5">
            @csrf

            <x-ui.field data-invalid="{{ $errors->has('email') ? 'true' : 'false' }}" class="gap-1.5">
                <x-ui.field.label for="email">
                    {{ __('mypolka.auth.signup.email') }} <span class="text-error-500">*</span>
                </x-ui.field.label>
                <x-form.icon-input icon="envelope" id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                    autocomplete="email" placeholder="{{ __('mypolka.auth.signup.emailPlaceholder') }}"
                    aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}" />
                @error('email')
                    <x-ui.field.error>{{ $message }}</x-ui.field.error>
                @enderror
            </x-ui.field>

            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                <x-ui.field data-invalid="{{ $errors->has('phone') ? 'true' : 'false' }}" class="gap-1.5">
                    <x-ui.field.label for="phone">
                        {{ __('mypolka.auth.signup.phone') }} <span class="text-error-500">*</span>
                    </x-ui.field.label>
                    <x-form.phone-input id="phone" name="phone" value="{{ old('phone') }}" required
                        autocomplete="tel" inputmode="tel" placeholder="{{ __('mypolka.auth.signup.phonePlaceholder') }}"
                        aria-invalid="{{ $errors->has('phone') ? 'true' : 'false' }}" />
                    @error('phone')
                        <x-ui.field.error>{{ $message }}</x-ui.field.error>
                    @enderror
                </x-ui.field>

                <x-ui.field data-invalid="{{ $errors->has('inn') ? 'true' : 'false' }}" class="gap-1.5">
                    <x-ui.field.label for="inn">
                        {{ __('mypolka.auth.signup.inn') }} <span class="text-error-500">*</span>
                    </x-ui.field.label>
                    <x-form.icon-input icon="file" id="inn" name="inn" type="text" value="{{ old('inn') }}" required maxlength="20"
                        autocomplete="off" inputmode="numeric" placeholder="{{ __('mypolka.auth.signup.innPlaceholder') }}"
                        aria-invalid="{{ $errors->has('inn') ? 'true' : 'false' }}" />
                    @error('inn')
                        <x-ui.field.error>{{ $message }}</x-ui.field.error>
                    @enderror
                </x-ui.field>
            </div>

            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                <x-ui.field data-invalid="{{ $errors->has('password') ? 'true' : 'false' }}" class="gap-1.5">
                    <x-ui.field.label for="password">
                        {{ __('mypolka.auth.signup.password') }} <span class="text-error-500">*</span>
                    </x-ui.field.label>
                    <x-form.icon-input icon="lock" id="password" name="password" type="password" required
                        autocomplete="new-password"
                        placeholder="{{ __('mypolka.auth.signup.passwordPlaceholder') }}"
                        aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}" />
                    @error('password')
                        <x-ui.field.error>{{ $message }}</x-ui.field.error>
                    @enderror
                </x-ui.field>

                <x-ui.field data-invalid="{{ $errors->has('password') ? 'true' : 'false' }}" class="gap-1.5">
                    <x-ui.field.label for="password_confirmation">
                        {{ __('mypolka.auth.signup.passwordConfirmation') }} <span class="text-error-500">*</span>
                    </x-ui.field.label>
                    <x-form.icon-input icon="lock" id="password_confirmation" name="password_confirmation"
                        type="password" required autocomplete="new-password"
                        placeholder="{{ __('mypolka.auth.signup.passwordConfirmationPlaceholder') }}" />
                </x-ui.field>
            </div>

            <x-ui.button type="submit" size="lg" class="w-full">
                {{ __('mypolka.auth.signup.submit') }}
            </x-ui.button>
        </form>

        <p class="mt-5 text-center text-sm text-gray-600 dark:text-gray-400">
            {{ __('mypolka.auth.signup.haveAccount') }}
            <a href="{{ route('login') }}"
                class="font-medium text-brand-500 hover:text-brand-600 dark:text-brand-400 dark:hover:text-brand-300">
                {{ __('mypolka.auth.signup.signIn') }}
            </a>
        </p>
    </x-main.auth.shell>
@endsection
