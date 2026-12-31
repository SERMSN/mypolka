@extends('layouts.fullscreen-layout')

@section('content')
    <div class="relative flex min-h-screen items-center justify-center bg-gray-50 px-4 py-10 dark:bg-gray-900">
        <div class="absolute end-4 top-4 flex items-center gap-2">
            <x-locale-switcher />
            <x-ui.button type="button" variant="outline" size="icon" class="size-10 rounded-full"
                aria-label="{{ __('mypolka.nav.theme') }}" x-on:click="$store.theme.toggle()">
                <x-svg.sun class="hidden size-5 dark:block" />
                <x-svg.moon class="size-5 dark:hidden" />
            </x-ui.button>
        </div>

        <div class="w-full max-w-md">
            <div class="mb-8 text-center">
                <x-brand.logo class="mb-5" />
                <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-brand-500 dark:text-brand-400">
                    {{ __('mypolka.admin.badge') }}
                </p>
                <h1 class="mt-2 text-title-sm font-semibold text-gray-900 dark:text-white sm:text-title-md">
                    {{ __('mypolka.admin.login.title') }}
                </h1>
                <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                    {{ __('mypolka.admin.login.subtitle') }}
                </p>
            </div>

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

            <x-ui.card class="gap-5 rounded-2xl p-6">
                <div class="flex items-center gap-2 text-xs text-gray-500 dark:text-gray-400">
                    <x-svg.key class="size-4 text-brand-500 dark:text-brand-400" />
                    {{ __('mypolka.admin.login.notice') }}
                </div>

                <form method="POST" action="{{ route('admin.login.store') }}" class="space-y-5">
                    @csrf

                    <x-ui.field data-invalid="{{ $errors->has('email') ? 'true' : 'false' }}" class="gap-1.5">
                        <x-ui.field.label for="email">
                            {{ __('mypolka.admin.login.email') }} <span class="text-error-500">*</span>
                        </x-ui.field.label>
                        <x-form.icon-input icon="envelope" id="email" name="email" type="email"
                            value="{{ old('email') }}" required autofocus
                            autocomplete="username" placeholder="{{ __('mypolka.admin.login.emailPlaceholder') }}"
                            aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}" />
                        @error('email')
                            <x-ui.field.error>{{ $message }}</x-ui.field.error>
                        @enderror
                    </x-ui.field>

                    <x-ui.field data-invalid="{{ $errors->has('password') ? 'true' : 'false' }}" class="gap-1.5">
                        <x-ui.field.label for="password">
                            {{ __('mypolka.admin.login.password') }} <span class="text-error-500">*</span>
                        </x-ui.field.label>
                        <x-form.icon-input icon="lock" id="password" name="password" type="password" required
                            autocomplete="current-password" placeholder="{{ __('mypolka.admin.login.passwordPlaceholder') }}"
                            aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}" />
                        @error('password')
                            <x-ui.field.error>{{ $message }}</x-ui.field.error>
                        @enderror
                    </x-ui.field>

                    <label for="remember" class="flex w-fit cursor-pointer items-center gap-2.5 text-sm text-gray-600 dark:text-gray-400">
                        <input id="remember" name="remember" type="checkbox" value="1" @checked(old('remember'))
                            class="size-4 rounded border-gray-300 accent-brand-500 dark:border-gray-700 dark:bg-gray-900" />
                        {{ __('mypolka.admin.login.remember') }}
                    </label>

                    <x-ui.button type="submit" size="lg" class="w-full">
                        {{ __('mypolka.admin.login.submit') }}
                    </x-ui.button>
                </form>
            </x-ui.card>

            <p class="mt-5 text-center text-sm">
                <a href="{{ route('home') }}" class="font-medium text-brand-500 hover:text-brand-600 dark:text-brand-400 dark:hover:text-brand-300">
                    {{ __('mypolka.admin.login.backHome') }}
                </a>
            </p>
        </div>
    </div>
@endsection
