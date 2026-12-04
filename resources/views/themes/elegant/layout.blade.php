<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ $resolvedTheme['theme_type'] ?? 'elegant' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $pageTitle ?? ($resolvedTheme['theme_name'] ?? 'Elegant') }}</title>
    @if (! empty($metaDescription))
        <meta name="description" content="{{ $metaDescription }}">
    @endif
    <link rel="stylesheet" href="{{ asset($resolvedTheme['stylesheet'] ?? 'css/themes/elegant.css') }}">
    <style>{!! $resolvedTheme['inline_css'] ?? '' !!}</style>
</head>
<body class="theme-elegant layout-{{ $resolvedTheme['layout']['layout_mode'] ?? 'boxed' }}" data-theme="{{ $resolvedTheme['theme_type'] ?? 'elegant' }}">
    @yield('preview-bar')

    @include('themes.elegant.components.navbar', [
        'brandName' => $brandName ?? ($website->website_name ?? ($resolvedTheme['theme_name'] ?? 'Elegant')),
        'resolvedTheme' => $resolvedTheme,
        'website' => $website ?? null,
    ])

    <main>
        @yield('content')
    </main>

    @include('themes.elegant.components.footer', [
        'brandName' => $brandName ?? ($website->website_name ?? ($resolvedTheme['theme_name'] ?? 'Elegant')),
        'resolvedTheme' => $resolvedTheme,
    ])
</body>
</html>
