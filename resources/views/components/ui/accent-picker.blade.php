@props(['menuId' => 'accent-menu'])

@php
    $accentOptions = ['brand', 'green', 'blue', 'purple', 'red'];
    $triggerLabel = __('mypolka.landing.appearance.accent.trigger');
    $currentLabel = __('mypolka.landing.appearance.accent.options.brand.label');
@endphp

<div class="accent-control relative" data-accent-picker>
    <x-ui.button variant="outline" size="icon-lg" class="relative" data-accent-toggle
        data-accent-prefix="{{ $triggerLabel }}"
        aria-haspopup="menu" aria-expanded="false" aria-controls="{{ $menuId }}"
        aria-label="{{ $triggerLabel }}: {{ $currentLabel }}"
        title="{{ $triggerLabel }}: {{ $currentLabel }}">
        <span class="accent-control__orb block size-5 rounded-full" aria-hidden="true"></span>
    </x-ui.button>

    <div class="accent-control__menu absolute end-0 top-full z-[100] mt-3 w-[17rem] max-w-[calc(100vw-2rem)] rounded-2xl border border-gray-200 bg-white p-2 shadow-xl dark:border-gray-800 dark:bg-gray-900"
        id="{{ $menuId }}" data-accent-menu role="menu" aria-hidden="true" hidden>
        <p class="flex items-center gap-2 px-2 pt-2 pb-1 text-[10px] font-semibold tracking-[0.14em] text-gray-500 uppercase dark:text-gray-400">
            <span class="size-1.5 rounded-full bg-brand-500" aria-hidden="true"></span>
            {{ __('mypolka.landing.appearance.accent.title') }}
        </p>
        <p class="px-2 pb-2 text-xs text-gray-500 dark:text-gray-400">
            {{ __('mypolka.landing.appearance.accent.hint') }}
        </p>

        <div class="grid gap-0.5">
            @foreach ($accentOptions as $accent)
                <button type="button"
                    class="accent-choice group flex w-full items-center gap-3 rounded-xl px-2 py-2 text-left transition-colors hover:bg-gray-50 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500/30 dark:hover:bg-white/5 {{ $accent === 'brand' ? 'is-active' : '' }}"
                    role="menuitemradio" aria-checked="{{ $accent === 'brand' ? 'true' : 'false' }}"
                    data-accent-option="{{ $accent }}"
                    data-accent-label="{{ __('mypolka.landing.appearance.accent.options.' . $accent . '.label') }}">
                    <span class="accent-swatch accent-swatch--{{ $accent }} block size-8 shrink-0 rounded-full" aria-hidden="true"></span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-medium text-gray-800 dark:text-white/90">
                            {{ __('mypolka.landing.appearance.accent.options.' . $accent . '.label') }}
                        </span>
                        <span class="mt-0.5 block font-mono text-[10px] text-gray-500 dark:text-gray-400">
                            {{ __('mypolka.landing.appearance.accent.options.' . $accent . '.hint') }}
                        </span>
                    </span>
                    <span class="accent-choice__check ms-auto text-brand-500 dark:text-brand-400" aria-hidden="true">
                        <x-svg.check class="size-4" />
                    </span>
                </button>
            @endforeach
        </div>

        <p class="mt-2 flex items-center gap-2 border-t border-gray-200 px-2 pt-2 text-[10px] text-gray-500 dark:border-gray-800 dark:text-gray-400">
            <span class="inline-flex items-center gap-0.5" aria-hidden="true">
                <i class="inline-block size-1 rounded-full bg-brand-500"></i>
                <i class="inline-block size-1 rounded-full bg-brand-500/60"></i>
                <i class="inline-block size-1 rounded-full bg-brand-500/30"></i>
            </span>
            {{ __('mypolka.landing.appearance.accent.saved') }}
        </p>
    </div>
</div>
