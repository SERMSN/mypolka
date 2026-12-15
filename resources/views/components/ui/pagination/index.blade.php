@use('App\Support\TwMerge')
@props(['label' => null])
@php
    $classes = TwMerge::merge(
        'mx-auto flex w-full justify-center',
        $attributes->get('class')
    );
@endphp
<nav role="navigation" aria-label="{{ $label ?? __('mypolka.pagination.label') }}" data-slot="pagination" {{ $attributes->except('class') }} class="{{ $classes }}">{{ $slot }}</nav>
