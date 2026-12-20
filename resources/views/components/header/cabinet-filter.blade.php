@use('App\Support\Cabinet\CabinetPeriod')
@php
    $authUser = auth()->user();
    $activeStore = $authUser
        ? app(\App\Services\Stores\StoreContext::class)->current($authUser)
        : null;
    $marketplaceKeys = collect(['ozon', 'wildberries', 'yandex_market'])
        ->merge(array_keys(config('marketplaces', [])))
        ->unique()
        ->filter(fn (string $key): bool => (bool) config('marketplaces.'.$key));

    if ($activeStore?->marketplace && config('marketplaces.'.$activeStore->marketplace)) {
        $marketplaceKeys = collect([$activeStore->marketplace]);
    }

    $showMarketplaceFilter = $marketplaceKeys->isNotEmpty();
    $allowAllMarketplaces = $marketplaceKeys->count() > 1;
@endphp

<div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('mypolka.cabinet.filter.label') }}">
    @if ($showMarketplaceFilter)
        <div class="flex items-center gap-0.5 rounded-xl border border-gray-200 bg-gray-50 p-1 dark:border-gray-800 dark:bg-white/[0.03]"
            role="group" aria-label="{{ __('mypolka.cabinet.filter.marketplace') }}">
            @if ($allowAllMarketplaces)
                <button type="button" aria-pressed="true"
                    x-on:click="$store.cabinetFilter.setMarketplace('all')"
                    x-bind:aria-pressed="$store.cabinetFilter.marketplace === 'all' ? 'true' : 'false'"
                    x-bind:class="$store.cabinetFilter.marketplace === 'all'
                        ? 'bg-white text-gray-900 shadow-theme-xs dark:bg-gray-900 dark:text-white'
                        : 'text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200'"
                    class="inline-flex h-8 items-center rounded-lg px-2.5 text-xs font-medium whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-brand-500/30 focus-visible:outline-hidden">
                    {{ __('mypolka.cabinet.filter.all') }}
                </button>
            @endif

            @foreach ($marketplaceKeys as $key)
                @php($marketplace = config('marketplaces.'.$key))
                <button type="button" aria-pressed="false"
                    x-on:click="$store.cabinetFilter.setMarketplace('{{ $key }}')"
                    x-bind:aria-pressed="$store.cabinetFilter.marketplace === '{{ $key }}' ? 'true' : 'false'"
                    x-bind:class="$store.cabinetFilter.marketplace === '{{ $key }}'
                        ? 'bg-white text-gray-900 shadow-theme-xs dark:bg-gray-900 dark:text-white'
                        : 'text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200'"
                    class="inline-flex h-8 items-center gap-1.5 rounded-lg px-2.5 text-xs font-medium whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-brand-500/30 focus-visible:outline-hidden">
                    <span class="size-2 shrink-0 rounded-full {{ $marketplace['dot_class'] }}"></span>
                    {{ __($marketplace['short_label'] ?? $marketplace['label']) }}
                </button>
            @endforeach
        </div>
    @endif

    <x-ui.dropdown-menu>
        <x-ui.dropdown-menu.trigger as-child>
            <x-ui.button variant="outline" size="sm" class="gap-2 px-3">
                <x-svg.calendar class="size-4" />
                @foreach (CabinetPeriod::cases() as $period)
                    <span x-show="$store.cabinetFilter.period === '{{ $period->value }}'" x-cloak class="whitespace-nowrap">
                        {{ $period->label() }}
                    </span>
                @endforeach
                <x-svg.chevron-down class="size-4" />
            </x-ui.button>
        </x-ui.dropdown-menu.trigger>

        <x-ui.dropdown-menu.content align="end" class="w-56 p-2">
            @foreach (CabinetPeriod::cases() as $period)
                <div x-on:click="$store.cabinetFilter.setPeriod('{{ $period->value }}')">
                    <x-ui.dropdown-menu.item class="p-0">
                        <span class="flex w-full items-center gap-3 px-3 py-2.5">
                            <span class="flex-1">{{ $period->label() }}</span>
                            <x-svg.check x-show="$store.cabinetFilter.period === '{{ $period->value }}'" x-cloak
                                class="size-4 text-brand-500 dark:text-brand-400" />
                        </span>
                    </x-ui.dropdown-menu.item>
                </div>
            @endforeach
        </x-ui.dropdown-menu.content>
    </x-ui.dropdown-menu>
</div>
