<header class="sticky top-0 z-30 flex h-20 items-center gap-3 border-b border-gray-200 bg-white/95 px-4 backdrop-blur-sm sm:px-6 dark:border-gray-800 dark:bg-gray-900/95">
    <button type="button" x-on:click="sidebarOpen = !sidebarOpen"
        class="flex size-10 items-center justify-center rounded-lg border border-gray-200 text-gray-600 transition hover:bg-gray-50 xl:hidden dark:border-gray-800 dark:text-gray-400 dark:hover:bg-white/5"
        aria-label="{{ __('mypolka.admin.header.menu') }}">
        <x-svg.menu class="size-5" />
    </button>

    <div class="min-w-0 flex-1">
        <p class="truncate text-[11px] font-semibold uppercase tracking-wide text-brand-500 dark:text-brand-400">
            {{ __('mypolka.admin.badge') }}
        </p>
        <p class="truncate text-sm font-semibold text-gray-800 dark:text-white/90">
            @yield('page-title', __('mypolka.admin.nav.dashboard'))
        </p>
    </div>

    <x-locale-switcher />

    <button type="button" x-on:click="$store.theme.toggle()"
        class="flex size-10 items-center justify-center rounded-lg border border-gray-200 text-gray-600 transition hover:bg-gray-50 dark:border-gray-800 dark:text-gray-400 dark:hover:bg-white/5"
        aria-label="{{ __('mypolka.nav.theme') }}">
        <x-svg.sun class="hidden size-5 dark:block" />
        <x-svg.moon class="size-5 dark:hidden" />
    </button>

    @if ($currentAdmin !== null)
        <div class="hidden text-end sm:block">
            <p class="max-w-40 truncate text-sm font-medium text-gray-800 dark:text-white/90">{{ $currentAdmin->name }}</p>
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $currentAdmin->role?->localizedName() }}</p>
        </div>

        <form method="POST" action="{{ route('admin.logout') }}">
            @csrf
            <x-ui.button type="submit" variant="outline" size="sm">
                {{ __('mypolka.admin.nav.logout') }}
            </x-ui.button>
        </form>
    @endif
</header>
