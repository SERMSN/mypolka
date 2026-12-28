<header
    class="sticky top-0 z-50 flex w-full shrink-0 border-gray-200 bg-white xl:border-b dark:border-gray-800 dark:bg-gray-900"
    x-data="{
        isApplicationMenuOpen: false,
        toggleApplicationMenu() {
            this.isApplicationMenuOpen = !this.isApplicationMenuOpen;
        }
    }">
    <div class="flex grow flex-col items-center justify-between xl:flex-row xl:px-6">
        <!-- Left side content -->
        <div
            class="flex w-full items-center justify-between gap-2 border-b border-gray-200 px-3 py-3 sm:gap-4 xl:w-auto xl:justify-normal xl:border-b-0 xl:px-0 xl:py-4 dark:border-gray-800">

            <!-- Desktop sidebar toggle (xl and up) -->
            <x-ui.button variant="outline" size="icon" class="hidden text-gray-500 xl:inline-flex lg:size-11 dark:text-gray-400"
                aria-label="{{ __('mypolka.header.toggleSidebar') }}" @click.stop="$store.sidebar.toggleExpanded()">
                <x-svg.chevrons-left x-show="$store.sidebar.isExpanded" x-cloak class="size-5 rtl:rotate-180" />
                <x-svg.chevrons-right x-show="!$store.sidebar.isExpanded" x-cloak class="size-5 rtl:rotate-180" />
            </x-ui.button>

            <!-- Mobile sidebar toggle (below xl) -->
            <x-ui.button variant="outline" size="icon" class="text-gray-500 xl:hidden lg:size-11 dark:text-gray-400"
                aria-label="{{ __('mypolka.header.toggleSidebar') }}" @click.stop="$store.sidebar.toggleMobileOpen()">
                <x-svg.chevrons-left x-show="$store.sidebar.isMobileOpen" x-cloak class="size-5 rtl:rotate-180" />
                <x-svg.chevrons-right x-show="!$store.sidebar.isMobileOpen" x-cloak class="size-5 rtl:rotate-180" />
            </x-ui.button>

            <!-- Logo (mobile only) -->
            <x-brand.logo class="xl:hidden" />

            <!-- Application menu toggle (mobile only) -->
            <x-ui.button variant="ghost" size="icon" aria-label="{{ __('mypolka.header.toggleMenu') }}"
                class="text-gray-700 xl:hidden dark:text-gray-400" @click="toggleApplicationMenu()">
                <x-svg.horizontal-dots />
            </x-ui.button>
        </div>

        <!-- Right side content -->
        <div :class="isApplicationMenuOpen ? 'flex' : 'hidden'"
            class="w-full min-w-0 flex-wrap items-center justify-end gap-4 px-5 py-4 shadow-theme-md xl:flex xl:flex-nowrap xl:px-0 xl:shadow-none">
            <x-header.store-switcher />

            <x-header.cabinet-filter />

            <div class="flex shrink-0 items-center gap-3">
                <x-ui.accent-picker menu-id="header-accent-menu" />

                <!-- Theme toggler -->
                <x-ui.button variant="outline" size="icon-lg" class="relative"
                    aria-label="{{ __('mypolka.header.toggleTheme') }}" @click="$store.theme.toggle()">
                    <x-svg.sun class="hidden size-5 dark:block" />
                    <x-svg.moon class="size-5 dark:hidden" />
                </x-ui.button>
                <x-header.user-dropdown />
            </div>
        </div>
    </div>
</header>
