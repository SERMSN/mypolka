@php
    $authUser = auth()->user();
    $authSeller = $authUser?->seller;
    $avatarUrl = $authSeller?->avatar_path ? $authSeller->avatar_url : null;
    $initial = $authUser ? mb_strtoupper(mb_substr($authUser->name, 0, 1)) : '?';
@endphp

<x-ui.dropdown-menu>
    <x-ui.dropdown-menu.trigger class="dropdown-toggle flex items-center text-gray-700 dark:text-gray-400"
        aria-label="{{ __('mypolka.header.accountMenu') }}">
        @if ($avatarUrl)
            <span class="me-3 size-11 overflow-hidden rounded-lg">
                <img width="44" height="44" src="{{ $avatarUrl }}" alt="{{ __('mypolka.profile.avatarAlt') }}"
                    class="size-11 object-cover" />
            </span>
        @else
            <span class="me-3 flex size-11 items-center justify-center rounded-lg bg-brand-50 text-sm font-semibold text-brand-600 dark:bg-brand-500/15 dark:text-brand-400">
                {{ $initial }}
            </span>
        @endif

        <span class="me-1 block max-w-32 truncate text-sm font-medium">{{ $authUser?->name }}</span>

        <x-svg.chevron-down class="size-5 text-gray-500 duration-200 dark:text-gray-400"
            x-bind:class="open ? 'rotate-180' : 'rotate-0'" />
    </x-ui.dropdown-menu.trigger>

    <x-ui.dropdown-menu.content align="end" :side-offset="12" class="w-65 p-3">
        <div class="px-3 py-2">
            <span class="block text-sm font-medium text-gray-700 dark:text-gray-400">{{ $authUser?->name }}</span>
            <span class="mt-0.5 block text-xs text-gray-500 dark:text-gray-400">{{ $authUser?->email }}</span>
        </div>

        <x-ui.dropdown-menu.separator />

        <x-ui.dropdown-menu.item to="{{ route('profile.edit') }}">
            <x-svg.user-circle class="size-6" />
            {{ __('mypolka.user_menu.editProfile') }}
        </x-ui.dropdown-menu.item>

        <x-ui.dropdown-menu.item to="{{ route('profile.edit') }}">
            <x-svg.gear class="size-6" />
            {{ __('mypolka.user_menu.accountSettings') }}
        </x-ui.dropdown-menu.item>

        <x-ui.dropdown-menu.item to="{{ route('profile.edit') }}">
            <x-svg.info-circle class="size-6" />
            {{ __('mypolka.user_menu.support') }}
        </x-ui.dropdown-menu.item>

        <x-ui.dropdown-menu.separator />

        <x-ui.dropdown-menu.sub>
            <x-ui.dropdown-menu.sub-trigger show-icon>
                <x-svg.globe class="size-6" />
                <span>{{ __('mypolka.user_menu.language') }}</span>
                <x-ui.badge variant="light" color="gray" size="sm" class="ms-auto">
                    {{ strtoupper(app()->getLocale()) }}
                </x-ui.badge>
            </x-ui.dropdown-menu.sub-trigger>

            <x-ui.dropdown-menu.sub-content class="w-56 p-2">
                @foreach (config('app.available_locales', ['en']) as $locale)
                    <x-ui.dropdown-menu.item
                        to="{{ route('locale.switch', ['locale' => $locale]) }}"
                        class="flex items-center justify-between gap-2 {{ app()->getLocale() === $locale ? 'bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-400' : '' }}">
                        <span class="flex items-center gap-2">
                            <span class="size-1.5 rounded-full {{ app()->getLocale() === $locale ? 'bg-brand-500 dark:bg-brand-400' : 'opacity-0' }}"></span>
                            {{ __('mypolka.locales.' . $locale) }}
                        </span>
                        @if (app()->getLocale() === $locale)
                            <x-svg.check class="size-4 text-brand-500 dark:text-brand-400" />
                        @endif
                    </x-ui.dropdown-menu.item>
                @endforeach
            </x-ui.dropdown-menu.sub-content>
        </x-ui.dropdown-menu.sub>

        <x-ui.dropdown-menu.separator />

        <form id="logout-form" method="POST" action="{{ route('logout') }}" class="hidden">@csrf</form>
        <x-ui.dropdown-menu.item variant="destructive" x-on:click.capture="document.getElementById('logout-form').submit()">
            <x-svg.log-out />
            {{ __('mypolka.user_menu.signOut') }}
        </x-ui.dropdown-menu.item>
    </x-ui.dropdown-menu.content>
</x-ui.dropdown-menu>
