@use('App\Services\Stores\StoreContext')

@php
    $authUser = auth()->user();
    $context = app(StoreContext::class);
    $stores = $authUser ? $authUser->stores()->orderBy('id')->get() : collect();
    $activeStore = $authUser ? $context->current($authUser) : null;
    $isAllStores = $authUser ? $context->isAll($authUser) : false;
@endphp

@if ($authUser)
    @if ($stores->isEmpty())
        <x-ui.button as="a" :href="route('stores.create')" variant="outline" size="sm" class="gap-2">
            <x-svg.plus class="size-4" />
            {{ __('mypolka.stores.create') }}
        </x-ui.button>
    @else
        <x-ui.dropdown-menu>
            <x-ui.dropdown-menu.trigger as-child>
                <x-ui.button variant="outline" size="sm" class="gap-2"
                    aria-label="{{ __('mypolka.stores.switcherLabel') }}">
                    @if ($isAllStores)
                        <x-svg.stores class="size-5" />
                    @else
                        <span aria-hidden="true" class="flex size-6 items-center justify-center rounded-md bg-brand-50 text-xs font-semibold text-brand-600 dark:bg-brand-500/15 dark:text-brand-400">
                            {{ mb_strtoupper(mb_substr($activeStore?->store_name ?? '?', 0, 1)) }}
                        </span>
                    @endif
                    <span class="max-w-32 truncate">
                        {{ $isAllStores ? __('mypolka.stores.all_stores') : ($activeStore?->store_name ?? __('mypolka.stores.empty')) }}
                    </span>
                    <x-svg.chevron-down class="size-4" />
                </x-ui.button>
            </x-ui.dropdown-menu.trigger>

            <x-ui.dropdown-menu.content align="end" class="w-80 p-2">
                <div class="px-3 py-2">
                    <p class="text-[11px] font-medium tracking-wide text-gray-400 uppercase">
                        {{ __('mypolka.stores.title') }}
                    </p>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        {{ $isAllStores ? __('mypolka.stores.all_stores') : $activeStore?->marketplaceLabel() }}
                    </p>
                </div>

                <x-ui.dropdown-menu.separator />

                <x-ui.dropdown-menu.item class="p-0">
                    <form method="POST" action="{{ route('stores.activate-all') }}" class="w-full">
                        @csrf
                        <input type="hidden" name="redirect" value="{{ request()->getRequestUri() }}" />
                        <button type="submit" class="flex w-full items-center gap-3 rounded-lg px-3 py-2.5 text-start">
                            <span aria-hidden="true" class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-400">
                                <x-svg.stores class="size-4" />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-medium text-gray-700 dark:text-gray-200">
                                    {{ __('mypolka.stores.all_stores') }}
                                </span>
                            </span>
                            @if ($isAllStores)
                                <x-svg.check class="size-4 shrink-0 text-brand-500 dark:text-brand-400" />
                            @endif
                        </button>
                    </form>
                </x-ui.dropdown-menu.item>

                <x-ui.dropdown-menu.separator />

                @foreach ($stores as $store)
                    <x-ui.dropdown-menu.item class="p-0">
                        <form method="POST" action="{{ route('stores.activate', $store) }}" class="w-full">
                            @csrf
                            <input type="hidden" name="redirect" value="{{ request()->getRequestUri() }}" />
                            <button type="submit" class="flex w-full items-start gap-3 rounded-lg px-3 py-2.5 text-start">
                                <span aria-hidden="true" class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-xs font-semibold text-brand-600 dark:bg-brand-500/15 dark:text-brand-400">
                                    {{ mb_strtoupper(mb_substr($store->store_name, 0, 1)) }}
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-medium text-gray-700 dark:text-gray-200">
                                        {{ $store->store_name }}
                                    </span>
                                    <span class="mt-0.5 block truncate text-xs text-gray-500 dark:text-gray-400">
                                        {{ $store->marketplaceLabel() }}
                                    </span>
                                </span>
                                @if (! $isAllStores && $activeStore?->id === $store->id)
                                    <x-svg.check class="mt-1 size-4 shrink-0 text-brand-500 dark:text-brand-400" />
                                @endif
                            </button>
                        </form>
                    </x-ui.dropdown-menu.item>
                @endforeach

                <x-ui.dropdown-menu.separator />

                <x-ui.dropdown-menu.item to="{{ route('stores.index') }}">
                    <x-svg.gear class="size-5" />
                    {{ __('mypolka.stores.manage') }}
                </x-ui.dropdown-menu.item>
            </x-ui.dropdown-menu.content>
        </x-ui.dropdown-menu>
    @endif
@endif
