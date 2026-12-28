@props(['title', 'subtitle' => null])

<div class="relative z-1 min-h-screen bg-white p-6 sm:p-0 dark:bg-gray-900">
    <div class="relative flex min-h-screen w-full flex-col justify-center lg:flex-row dark:bg-gray-900">
        <div class="flex w-full flex-1 flex-col lg:w-1/2">
            <div class="mx-auto flex w-full max-w-md items-center justify-between gap-4 pt-6 sm:pt-10">
                <a href="{{ route('home') }}"
                    class="inline-flex items-center gap-2 text-sm text-gray-500 transition-colors hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-300">
                    <x-svg.chevron-left class="size-5 rtl:rotate-180" />
                    {{ __('mypolka.auth.backHome') }}
                </a>
                <div class="flex items-center gap-2">
                    <x-ui.accent-picker menu-id="auth-accent-menu" />
                    <x-locale-switcher />
                </div>
            </div>
            <div class="mx-auto flex w-full max-w-md flex-1 flex-col justify-center py-8">
                <div class="mb-8">
                    <x-brand.logo class="mb-6" />
                    <h1 class="mb-2 text-title-sm font-semibold text-gray-800 sm:text-title-md dark:text-white/90">
                        {{ $title }}
                    </h1>
                    @if ($subtitle)
                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ $subtitle }}</p>
                    @endif
                </div>

                {{ $slot }}
            </div>
        </div>

        <div class="relative hidden min-h-screen w-full items-center justify-center overflow-hidden bg-brand-950 lg:flex lg:w-1/2 dark:bg-white/5">
            <x-common.common-grid-shape />
            <div class="relative z-1 flex max-w-sm flex-col items-center px-8 text-center">
                <x-brand.logo tone="light" />
                <p class="mt-6 text-base leading-7 text-gray-300 dark:text-white/70">
                    {{ __('mypolka.auth.splitTagline') }}
                </p>

                <ul class="mt-8 w-full space-y-3 text-start">
                    @foreach (['revenue', 'marketplaces', 'theme'] as $highlight)
                        <li class="flex items-start gap-3 rounded-xl bg-white/5 px-4 py-3 text-sm text-gray-200">
                            <x-svg.check-circle class="mt-0.5 size-5 shrink-0 text-success-400" />
                            <span>{{ __('mypolka.auth.highlight.' . $highlight) }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>

        <div class="fixed end-6 bottom-6 z-50">
            <x-ui.button size="icon-lg" class="size-14 rounded-full" aria-label="{{ __('mypolka.nav.theme') }}"
                @click="$store.theme.toggle()">
                <x-svg.sun class="hidden size-5 dark:block" />
                <x-svg.moon class="size-5 dark:hidden" />
            </x-ui.button>
        </div>
    </div>
</div>
