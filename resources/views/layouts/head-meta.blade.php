@php
    $pageMeta = config('page-meta.' . str_replace('.', '\.', '/' . trim(request()->path(), '/')));
    $appName = config('app.name', 'myPolka');
    $metaTitle = $metaTitle ?? (isset($pageMeta['title'])
        ? __($pageMeta['title'])
        : ($title ?? $appName));
    $metaDescription = $metaDescription ?? (isset($pageMeta['description'])
        ? __($pageMeta['description'])
        : __('mypolka.meta.default.description'));
@endphp
<title>{{ $metaTitle }}</title>
<meta name="description" content="{{ $metaDescription }}">
