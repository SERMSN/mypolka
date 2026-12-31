@php
@endphp

<aside class="fixed inset-y-0 start-0 z-50 w-64 transform border-e border-gray-200 bg-white transition-transform duration-300 xl:translate-x-0 dark:border-gray-800 dark:bg-gray-900"
    x-bind:class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'">
    <div class="flex h-full flex-col">
        <div class="flex h-20 items-center gap-2.5 px-5">
            <a href="{{ route('admin.dashboard') }}" class="inline-flex items-center" aria-label="{{ config('app.name', 'myPolka') }}">
                <x-brand.wordmark class="h-8 w-auto" />
            </a>
            <span class="rounded-md bg-brand-50 px-2 py-1 text-[10px] font-bold uppercase tracking-wide text-brand-600 dark:bg-brand-500/15 dark:text-brand-400">
                Admin
            </span>
        </div>

        <nav class="flex-1 space-y-6 overflow-y-auto px-4 py-5" aria-label="{{ __('mypolka.admin.badge') }}">
            <div>
                <p class="px-3 text-[11px] font-semibold uppercase tracking-wide text-gray-400 dark:text-gray-500">
                    {{ __('mypolka.admin.nav.section_main') }}
                </p>
                <a href="{{ route('admin.dashboard') }}"
                    class="mt-2 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs('admin.dashboard') ? 'bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-400' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white' }}">
                    <x-svg.list class="size-5" />
                    {{ __('mypolka.admin.nav.dashboard') }}
                </a>
            </div>

            <div>
                <p class="px-3 text-[11px] font-semibold uppercase tracking-wide text-gray-400 dark:text-gray-500">
                    {{ __('mypolka.admin.nav.section_management') }}
                </p>
                <div class="mt-2 space-y-1">
                    <a href="{{ route('admin.users.index') }}"
                        class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs('admin.users.*') ? 'bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-400' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white' }}">
                        <x-svg.users class="size-5" />
                        {{ __('mypolka.admin.nav.users') }}
                    </a>
                    <a href="{{ route('admin.stores.index') }}"
                        class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs('admin.stores.*') ? 'bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-400' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white' }}">
                        <x-svg.stores class="size-5" />
                        {{ __('mypolka.admin.nav.stores') }}
                    </a>
                    <a href="{{ route('admin.plans.index') }}"
                        class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs('admin.plans.*') ? 'bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-400' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white' }}">
                        <x-svg.tag class="size-5" />
                        {{ __('mypolka.admin.nav.plans') }}
                    </a>
                    <a href="{{ route('admin.subscriptions.index') }}"
                        class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs('admin.subscriptions.*') ? 'bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-400' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white' }}">
                        <x-svg.wallet class="size-5" />
                        {{ __('mypolka.admin.nav.subscriptions') }}
                    </a>
                </div>
            </div>

            <div>
                <p class="px-3 text-[11px] font-semibold uppercase tracking-wide text-gray-400 dark:text-gray-500">
                    {{ __('mypolka.admin.nav.section_system') }}
                </p>
                <div class="mt-2 space-y-1">
                    <a href="{{ route('admin.settings.index') }}"
                        class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs('admin.settings.*') ? 'bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-400' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white' }}">
                        <x-svg.gear class="size-5" />
                        {{ __('mypolka.admin.nav.settings') }}
                    </a>
                    <a href="{{ route('admin.sync.index') }}"
                        class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs('admin.sync.*') ? 'bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-400' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white' }}">
                        <x-svg.time class="size-5" />
                        {{ __('mypolka.admin.nav.sync') }}
                    </a>
                    <a href="{{ route('admin.system.index') }}"
                        class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs('admin.system.*') ? 'bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-400' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white' }}">
                        <x-svg.database class="size-5" />
                        {{ __('mypolka.admin.nav.system') }}
                    </a>
                    @if ($currentAdmin?->hasPermission('admin.cache.view'))
                        <a href="{{ route('admin.cache.index') }}"
                            class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs('admin.cache.*') ? 'bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-400' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white' }}">
                            <x-svg.layers class="size-5" />
                            {{ __('mypolka.admin.nav.cache') }}
                        </a>
                    @endif
                    <a href="{{ route('admin.admins.index') }}"
                        class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs('admin.admins.*') ? 'bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-400' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white' }}">
                        <x-svg.user class="size-5" />
                        {{ __('mypolka.admin.nav.admins') }}
                    </a>
                    <a href="{{ route('admin.audit.index') }}"
                        class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs('admin.audit.*') ? 'bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-400' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white' }}">
                        <x-svg.list class="size-5" />
                        {{ __('mypolka.admin.nav.audit') }}
                    </a>
                </div>
            </div>

            <a href="{{ route('home') }}"
                class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-gray-600 transition hover:bg-gray-50 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white">
                <x-svg.globe class="size-5" />
                {{ __('mypolka.admin.nav.site') }}
            </a>
        </nav>

        @if ($currentAdmin !== null)
            <div class="border-t border-gray-100 p-4 dark:border-gray-800">
                <div class="flex items-center gap-3">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-brand-50 text-sm font-semibold text-brand-600 dark:bg-brand-500/15 dark:text-brand-400">
                        {{ mb_strtoupper(mb_substr($currentAdmin->name, 0, 1)) }}
                    </span>
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold text-gray-800 dark:text-white/90">{{ $currentAdmin->name }}</p>
                        <p class="truncate text-xs text-gray-500 dark:text-gray-400">
                            {{ $currentAdmin->role?->localizedName() ?? __('mypolka.admin.header.role') }}
                        </p>
                    </div>
                </div>
            </div>
        @endif
    </div>
</aside>
