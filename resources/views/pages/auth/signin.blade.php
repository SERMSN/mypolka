@extends('layouts.fullscreen-layout')

@section('content')
    <x-main.auth.shell :title="__('mypolka.auth.signin.title')" :subtitle="__('mypolka.auth.signin.subtitle')">
        @if (session('status'))
            <x-ui.alert variant="success" class="mb-5 p-4">
                <x-svg.check-circle class="size-5" />
                <x-ui.alert.description>{{ session('status') }}</x-ui.alert.description>
            </x-ui.alert>
        @endif
        @if (session('error'))
            <x-ui.alert variant="destructive" class="mb-5 p-4">
                <x-svg.octagon-alert class="size-5" />
                <x-ui.alert.description>{{ session('error') }}</x-ui.alert.description>
            </x-ui.alert>
        @endif

        <form method="POST" action="{{ route('login.store') }}" class="space-y-5">
            @csrf

            <x-ui.field data-invalid="{{ $errors->has('identifier') ? 'true' : 'false' }}" class="gap-1.5">
                <x-ui.field.label for="identifier">
                    {{ __('mypolka.auth.signin.identifier') }} <span class="text-error-500">*</span>
                </x-ui.field.label>
                <x-ui.input id="identifier" name="identifier" type="text" value="{{ old('identifier') }}" required autofocus
                    autocomplete="username" placeholder="{{ __('mypolka.auth.signin.identifierPlaceholder') }}"
                    aria-invalid="{{ $errors->has('identifier') ? 'true' : 'false' }}" />
                @error('identifier')
                    <x-ui.field.error>{{ $message }}</x-ui.field.error>
                @enderror
            </x-ui.field>

            <x-ui.field data-invalid="{{ $errors->has('password') ? 'true' : 'false' }}" class="gap-1.5">
                <div class="flex items-center justify-between gap-2">
                    <x-ui.field.label for="password">
                        {{ __('mypolka.auth.signin.password') }} <span class="text-error-500">*</span>
                    </x-ui.field.label>
                    <a href="{{ route('password.request') }}"
                        class="text-sm font-medium text-brand-500 hover:text-brand-600 dark:text-brand-400 dark:hover:text-brand-300">
                        {{ __('mypolka.auth.signin.forgot') }}
                    </a>
                </div>
                <div x-data="{ showPassword: false }" class="relative">
                    <x-ui.input id="password" name="password" type="password" required
                        x-bind:type="showPassword ? 'text' : 'password'"
                        autocomplete="current-password" placeholder="{{ __('mypolka.auth.signin.passwordPlaceholder') }}"
                        class="pe-11" aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}" />
                    <button type="button"
                        class="absolute end-4 top-1/2 z-30 -translate-y-1/2 cursor-pointer text-gray-500 dark:text-gray-400"
                        x-on:click="showPassword = !showPassword"
                        x-bind:aria-label="showPassword ? {{ \Illuminate\Support\Js::from(__('mypolka.common.hidePassword')) }} : {{ \Illuminate\Support\Js::from(__('mypolka.common.showPassword')) }}">
                        <x-svg.eye x-show="!showPassword" class="size-5" />
                        <x-svg.eye-close x-show="showPassword" class="size-5" />
                    </button>
                </div>
                @error('password')
                    <x-ui.field.error>{{ $message }}</x-ui.field.error>
                @enderror
            </x-ui.field>

            <label for="remember" class="flex w-fit cursor-pointer items-center gap-2.5 text-sm text-gray-600 dark:text-gray-400">
                <input id="remember" name="remember" type="checkbox" value="1" @checked(old('remember'))
                    class="size-4 rounded border-gray-300 accent-brand-500 dark:border-gray-700 dark:bg-gray-900" />
                {{ __('mypolka.auth.signin.remember') }}
            </label>

            <x-ui.button type="submit" size="lg" class="w-full">
                {{ __('mypolka.auth.signin.submit') }}
            </x-ui.button>
        </form>

        <p class="mt-5 text-center text-sm text-gray-600 dark:text-gray-400">
            {{ __('mypolka.auth.signin.noAccount') }}
            <a href="{{ route('register') }}"
                class="font-medium text-brand-500 hover:text-brand-600 dark:text-brand-400 dark:hover:text-brand-300">
                {{ __('mypolka.auth.signin.createAccount') }}
            </a>
        </p>
    </x-main.auth.shell>
@endsection
