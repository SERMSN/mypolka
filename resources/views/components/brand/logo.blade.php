@props(['tone' => 'auto'])
@php
    $appName = config('app.name', 'myPolka');
    $lightLogo = asset('assets/images/logo/mypolka-logo.svg');
    $darkLogo = asset('assets/images/logo/mypolka-logo-dark.svg');
@endphp
<a href="{{ route('home') }}" {{ $attributes->merge(['class' => 'inline-flex items-center']) }}>
    @if ($tone === 'light')
        <img src="{{ $darkLogo }}" alt="{{ $appName }}" class="h-9 w-auto" />
    @elseif ($tone === 'dark')
        <img src="{{ $lightLogo }}" alt="{{ $appName }}" class="h-9 w-auto" />
    @else
        <img src="{{ $lightLogo }}" alt="{{ $appName }}" class="h-9 w-auto dark:hidden" />
        <img src="{{ $darkLogo }}" alt="{{ $appName }}" class="hidden h-9 w-auto dark:block" />
    @endif
</a>
