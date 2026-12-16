@props(['label', 'sortKey' => null, 'align' => 'start'])

<th scope="col" class="px-4 py-3 text-xs font-medium tracking-wide text-gray-500 uppercase dark:text-gray-400 {{ $align === 'end' ? 'text-end' : 'text-start' }} whitespace-nowrap"
    @if ($sortKey) x-bind:aria-sort="sort === '{{ $sortKey }}' ? (dir === 'asc' ? 'ascending' : 'descending') : null" @endif>
    @if ($sortKey)
        <button type="button" class="inline-flex items-center gap-1.5 transition-colors hover:text-brand-500 dark:hover:text-brand-400"
            x-on:click="setSort('{{ $sortKey }}')"
            aria-label="{{ __('mypolka.cabinet.table.sort', ['column' => $label]) }}">
            {{ $label }}
            <x-svg.arrow-up x-show="sort === '{{ $sortKey }}' && dir === 'asc'" x-cloak class="size-3.5" />
            <x-svg.arrow-down x-show="sort === '{{ $sortKey }}' && dir === 'desc'" x-cloak class="size-3.5" />
        </button>
    @else
        <span>{{ $label }}</span>
    @endif
</th>
