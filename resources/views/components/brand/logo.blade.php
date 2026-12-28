@props(['tone' => 'auto'])
@php
    $appName = config('app.name', 'myPolka');
@endphp
<a href="{{ route('home') }}" aria-label="{{ $appName }}" {{ $attributes->merge(['class' => 'inline-flex items-center']) }}>
    @if ($tone === 'light')
        <x-brand.wordmark class="h-9 w-auto brand-wordmark--on-dark" />
    @elseif ($tone === 'dark')
        <x-brand.wordmark class="h-9 w-auto brand-wordmark--on-light" />
    @else
        <x-brand.wordmark class="h-9 w-auto" />
    @endif
</a>
