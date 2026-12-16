@props([
    'align' => 'end',
    'variant' => 'outline',
    'size' => 'icon',
    'triggerClass' => null,
])

<x-ui.dropdown-menu>
    <x-ui.dropdown-menu.trigger as-child>
        <x-ui.button
            variant="{{ $variant }}"
            size="{{ $size }}"
            :class="$triggerClass"
            aria-label="{{ __('mypolka.locales.switch') }}">
            <x-svg.globe class="size-5" />
        </x-ui.button>
    </x-ui.dropdown-menu.trigger>

    <x-ui.dropdown-menu.content :align="$align" class="w-44 min-w-0 p-2">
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
    </x-ui.dropdown-menu.content>
</x-ui.dropdown-menu>
