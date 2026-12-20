@php
    $faviconVersion = 0;
    foreach ([
        public_path('favicon.ico'),
        public_path('assets/images/favicon/favicon.svg'),
        public_path('assets/images/favicon/apple-touch-icon.png'),
    ] as $faviconPath) {
        if (is_file($faviconPath)) {
            $faviconVersion = max($faviconVersion, filemtime($faviconPath));
        }
    }
@endphp
<link rel="icon" href="{{ asset('favicon.ico') }}?v={{ $faviconVersion }}" sizes="any">
<link rel="icon" type="image/svg+xml" href="{{ asset('assets/images/favicon/favicon.svg') }}?v={{ $faviconVersion }}">
<link rel="apple-touch-icon" href="{{ asset('assets/images/favicon/apple-touch-icon.png') }}?v={{ $faviconVersion }}">
