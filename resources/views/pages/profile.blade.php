@extends('layouts.app')

@section('content')
    @php
        $initial = mb_strtoupper(mb_substr($user->name, 0, 1));
    @endphp

    <x-common.page-breadcrumb page-title="mypolka.profile.title" />

    <div class="mb-6">
        <h1 class="text-title-lg font-semibold text-gray-900 dark:text-white">
            {{ __('mypolka.profile.title') }}
        </h1>
    </div>

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        <div class="xl:col-span-2">
            <x-ui.card class="gap-6 rounded-2xl p-5 lg:p-6">
                @if ($errors->any())
                    <x-ui.alert variant="destructive" class="p-4">
                        <x-svg.octagon-alert class="size-5" />
                        <x-ui.alert.description>{{ __('mypolka.profile.errorTitle') }}</x-ui.alert.description>
                    </x-ui.alert>
                @endif

                <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="space-y-6">
                    @csrf
                    @method('PATCH')

                    <div>
                        <h2 class="text-title-lg font-semibold text-gray-900 dark:text-white">
                            {{ __('mypolka.profile.accountTitle') }}
                        </h2>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            {{ __('mypolka.profile.accountSubtitle') }}
                        </p>
                    </div>

                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        <x-ui.field data-invalid="{{ $errors->has('name') ? 'true' : 'false' }}" class="gap-1.5">
                            <x-ui.field.label for="name">
                                {{ __('mypolka.profile.name') }} <span class="text-error-500">*</span>
                            </x-ui.field.label>
                            <x-ui.input id="name" name="name" type="text" value="{{ old('name', $user->name) }}" required
                                autocomplete="name" placeholder="{{ __('mypolka.profile.namePlaceholder') }}"
                                aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}" />
                            @error('name')
                                <x-ui.field.error>{{ $message }}</x-ui.field.error>
                            @enderror
                        </x-ui.field>

                        <x-ui.field class="gap-1.5">
                            <x-ui.field.label for="email">
                                {{ __('mypolka.profile.email') }}
                            </x-ui.field.label>
                            <x-ui.input id="email" name="email" type="email" value="{{ $user->email }}" readonly
                                aria-readonly="true" autocomplete="email"
                                class="cursor-not-allowed bg-gray-50 text-gray-500 dark:bg-white/5 dark:text-gray-400" />
                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                {{ __('mypolka.profile.emailReadonlyHint') }}
                            </p>
                        </x-ui.field>

                        <x-ui.field data-invalid="{{ $errors->has('phone') ? 'true' : 'false' }}" class="gap-1.5">
                            <x-ui.field.label for="phone">{{ __('mypolka.profile.phone') }}</x-ui.field.label>
                            <x-ui.input id="phone" name="phone" type="tel"
                                value="{{ old('phone', \App\Support\PhoneNumber::format($user->phone)) }}"
                                inputmode="tel" autocomplete="tel" placeholder="{{ __('mypolka.profile.phonePlaceholder') }}"
                                aria-invalid="{{ $errors->has('phone') ? 'true' : 'false' }}" />
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.profile.phoneHint') }}</p>
                            @error('phone')
                                <x-ui.field.error>{{ $message }}</x-ui.field.error>
                            @enderror
                        </x-ui.field>

                        <x-ui.field data-invalid="{{ $errors->has('inn') ? 'true' : 'false' }}" class="gap-1.5">
                            <x-ui.field.label for="inn">{{ __('mypolka.profile.inn') }}</x-ui.field.label>
                            <x-ui.input id="inn" name="inn" type="text" value="{{ old('inn', $user->inn) }}"
                                inputmode="numeric" autocomplete="off" placeholder="{{ __('mypolka.profile.innPlaceholder') }}"
                                aria-invalid="{{ $errors->has('inn') ? 'true' : 'false' }}" />
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('mypolka.profile.innHint') }}</p>
                            @error('inn')
                                <x-ui.field.error>{{ $message }}</x-ui.field.error>
                            @enderror
                        </x-ui.field>
                    </div>

                    <div class="border-t border-gray-100 pt-6 dark:border-gray-800">
                        <div class="mb-5">
                            <h2 class="text-title-lg font-semibold text-gray-900 dark:text-white">
                                {{ __('mypolka.profile.avatarTitle') }}
                            </h2>
                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                {{ __('mypolka.profile.avatarSubtitle') }}
                            </p>
                        </div>

                        <x-ui.field data-invalid="{{ $errors->has('avatar') ? 'true' : 'false' }}" class="gap-2">
                            <x-ui.field.label for="avatar">{{ __('mypolka.profile.avatar') }}</x-ui.field.label>
                            <div x-data="{ preview: null }" class="flex flex-col gap-4 sm:flex-row sm:items-center">
                                <div class="shrink-0">
                                    @if ($user->avatar_path)
                                        <img x-show="!preview" x-cloak src="{{ $user->avatar_url }}"
                                            alt="{{ __('mypolka.profile.avatarAlt') }}"
                                            class="size-16 rounded-2xl object-cover" />
                                    @else
                                        <span x-show="!preview" x-cloak
                                            class="flex size-16 items-center justify-center rounded-2xl bg-brand-50 text-xl font-semibold text-brand-600 dark:bg-brand-500/15 dark:text-brand-400">
                                            {{ $initial }}
                                        </span>
                                    @endif
                                    <img x-show="preview" x-cloak :src="preview"
                                        alt="{{ __('mypolka.profile.avatarAlt') }}"
                                        class="size-16 rounded-2xl object-cover" />
                                </div>

                                <div class="flex-1">
                                    <x-ui.file-input id="avatar" name="avatar" accept="image/png,image/jpeg,image/webp"
                                        x-on:change="const file = $event.target.files[0]; if (file) { const reader = new FileReader(); reader.onload = (event) => { preview = event.target.result; }; reader.readAsDataURL(file); }" />
                                    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                                        {{ __('mypolka.profile.avatarHint') }}
                                    </p>
                                </div>
                            </div>
                            @error('avatar')
                                <x-ui.field.error>{{ $message }}</x-ui.field.error>
                            @enderror

                            @if ($user->avatar_path)
                                <label for="remove_avatar"
                                    class="mt-1 inline-flex w-fit cursor-pointer items-center gap-2.5 text-sm text-gray-600 dark:text-gray-400">
                                    <input id="remove_avatar" name="remove_avatar" type="checkbox" value="1"
                                        @checked(old('remove_avatar'))
                                        class="size-4 rounded border-gray-300 accent-brand-500 dark:border-gray-700 dark:bg-gray-900" />
                                    {{ __('mypolka.profile.removeAvatar') }}
                                </label>
                            @endif
                        </x-ui.field>
                    </div>

                    <div class="flex flex-col-reverse gap-3 border-t border-gray-100 pt-6 sm:flex-row sm:items-center sm:justify-end dark:border-gray-800">
                        <x-ui.button as="a" href="{{ route('dashboard') }}" variant="outline">
                            {{ __('mypolka.profile.backToDashboard') }}
                        </x-ui.button>
                        <x-ui.button type="submit">
                            {{ __('mypolka.profile.save') }}
                        </x-ui.button>
                    </div>
                </form>
            </x-ui.card>
        </div>

        <aside class="xl:col-span-1">
            <x-ui.card class="gap-5 rounded-2xl p-5 lg:p-6">
                <div class="flex flex-col items-center text-center">
                    @if ($user->avatar_path)
                        <img src="{{ $user->avatar_url }}" alt="{{ __('mypolka.profile.avatarAlt') }}"
                            class="size-20 rounded-2xl object-cover" />
                    @else
                        <span class="flex size-20 items-center justify-center rounded-2xl bg-brand-50 text-2xl font-semibold text-brand-600 dark:bg-brand-500/15 dark:text-brand-400">
                            {{ $initial }}
                        </span>
                    @endif
                    <h2 class="mt-4 text-title-lg font-semibold text-gray-900 dark:text-white">
                        {{ $user->name }}
                    </h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $user->email }}</p>
                </div>

                <dl class="space-y-3 border-t border-gray-100 pt-5 text-sm dark:border-gray-800">
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-gray-500 dark:text-gray-400">{{ __('mypolka.profile.owner') }}</dt>
                        <dd class="text-end font-medium text-gray-800 dark:text-white/90">{{ $user->name }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-gray-500 dark:text-gray-400">{{ __('mypolka.profile.inn') }}</dt>
                        <dd class="text-end font-medium text-gray-800 dark:text-white/90">{{ $user->inn ?: '—' }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-gray-500 dark:text-gray-400">{{ __('mypolka.profile.phone') }}</dt>
                        <dd class="text-end font-medium text-gray-800 dark:text-white/90">
                            {{ $user->phone ? \App\Support\PhoneNumber::format($user->phone) : '—' }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-gray-500 dark:text-gray-400">{{ __('mypolka.profile.accountSince') }}</dt>
                        <dd class="text-end font-medium text-gray-800 dark:text-white/90">{{ \App\Support\Format::date($user->created_at) }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-gray-500 dark:text-gray-400">{{ __('mypolka.profile.stores') }}</dt>
                        <dd class="text-end font-medium text-gray-800 dark:text-white/90">
                            <a href="{{ route('stores.index') }}" class="text-brand-600 hover:text-brand-700 dark:text-brand-400 dark:hover:text-brand-300">
                                {{ \App\Support\Format::number($storeCount) }}
                            </a>
                        </dd>
                    </div>
                </dl>

                <x-ui.button as="a" href="{{ route('stores.index') }}" variant="outline" class="w-full">
                    {{ __('mypolka.stores.manage') }}
                </x-ui.button>
            </x-ui.card>
        </aside>
    </div>
@endsection
