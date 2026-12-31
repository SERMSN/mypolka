@props(['text'])

<span class="group relative inline-flex shrink-0 rounded-full align-middle focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500/40"
    tabindex="0" aria-label="{{ $text }}">
    <x-svg.exclamation-circle class="size-4 text-gray-400 transition-colors group-hover:text-gray-600 group-focus:text-gray-600 dark:text-gray-500 dark:group-hover:text-gray-300 dark:group-focus:text-gray-300"
        aria-hidden="true" />
    <span role="tooltip" aria-hidden="true"
        class="pointer-events-none invisible absolute bottom-full start-0 z-50 mb-2 w-48 max-w-[calc(100vw-2rem)] rounded-lg bg-gray-900 px-3 py-2 text-start text-xs font-normal leading-5 text-white opacity-0 shadow-lg transition group-hover:visible group-hover:opacity-100 group-focus:visible group-focus:opacity-100 sm:start-1/2 sm:w-64 sm:-translate-x-1/2 dark:bg-gray-700">
        {{ $text }}
    </span>
</span>
