@extends('layouts.fullscreen-layout')

@section('content')
    <x-main.auth.shell :title="__('mypolka.auth.signup.title')" :subtitle="__('mypolka.auth.signup.subtitle')">
        <form method="POST" action="{{ route('register.store') }}" class="space-y-5">
            @csrf

            <x-ui.field data-invalid="{{ $errors->has('email') ? 'true' : 'false' }}" class="gap-1.5">
                <x-ui.field.label for="email">
                    {{ __('mypolka.auth.signup.email') }} <span class="text-error-500">*</span>
                </x-ui.field.label>
                <x-ui.input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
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
                    <x-ui.input id="phone" name="phone" type="tel" value="{{ old('phone') }}" required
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
                    <x-ui.input id="inn" name="inn" type="text" value="{{ old('inn') }}" required maxlength="20"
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
                    <div x-data="{ showPassword: false }" class="relative">
                        <x-ui.input id="password" name="password" type="password" required
                            x-bind:type="showPassword ? 'text' : 'password'" autocomplete="new-password"
                            placeholder="{{ __('mypolka.auth.signup.passwordPlaceholder') }}" class="pe-11"
                            aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}" />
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

                <x-ui.field data-invalid="{{ $errors->has('password') ? 'true' : 'false' }}" class="gap-1.5">
                    <x-ui.field.label for="password_confirmation">
                        {{ __('mypolka.auth.signup.passwordConfirmation') }} <span class="text-error-500">*</span>
                    </x-ui.field.label>
                    <div x-data="{ showPassword: false }" class="relative">
                        <x-ui.input id="password_confirmation" name="password_confirmation" type="password" required
                            x-bind:type="showPassword ? 'text' : 'password'" autocomplete="new-password"
                            placeholder="{{ __('mypolka.auth.signup.passwordConfirmationPlaceholder') }}" class="pe-11" />
                        <button type="button"
                            class="absolute end-4 top-1/2 z-30 -translate-y-1/2 cursor-pointer text-gray-500 dark:text-gray-400"
                            x-on:click="showPassword = !showPassword"
                            x-bind:aria-label="showPassword ? {{ \Illuminate\Support\Js::from(__('mypolka.common.hidePassword')) }} : {{ \Illuminate\Support\Js::from(__('mypolka.common.showPassword')) }}">
                            <x-svg.eye x-show="!showPassword" class="size-5" />
                            <x-svg.eye-close x-show="showPassword" class="size-5" />
                        </button>
                    </div>
                </x-ui.field>
            </div>

            <p class="flex items-start gap-2 rounded-lg border border-gray-100 bg-gray-50 px-3 py-2.5 text-xs leading-5 text-gray-500 dark:border-gray-800 dark:bg-white/3 dark:text-gray-400">
                <x-svg.info class="mt-0.5 size-4 shrink-0 text-brand-500" />
                <span>{{ __('mypolka.auth.signup.note') }}</span>
            </p>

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
