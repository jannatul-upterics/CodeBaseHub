<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ $resolvedTheme['theme_type'] ?? 'gothic' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $pageTitle ?? ($resolvedTheme['theme_name'] ?? 'Gothic') }}</title>
    @if (! empty($metaDescription))
        <meta name="description" content="{{ $metaDescription }}">
    @endif
    <link rel="stylesheet" href="{{ asset($resolvedTheme['stylesheet'] ?? 'css/themes/gothic.css') }}">
    <style>{!! $resolvedTheme['inline_css'] ?? '' !!}</style>
</head>
<body class="theme-gothic layout-{{ $resolvedTheme['layout']['layout_mode'] ?? 'boxed' }}" data-theme="{{ $resolvedTheme['theme_type'] ?? 'gothic' }}">
    @yield('preview-bar')

    @include('themes.gothic.components.navbar', [
        'brandName' => $brandName ?? ($website->website_name ?? ($resolvedTheme['theme_name'] ?? 'Gothic')),
        'resolvedTheme' => $resolvedTheme,
        'website' => $website ?? null,
    ])

    <main>
        @yield('content')
    </main>

    @include('themes.gothic.components.footer', [
        'brandName' => $brandName ?? ($website->website_name ?? ($resolvedTheme['theme_name'] ?? 'Gothic')),
        'resolvedTheme' => $resolvedTheme,
    ])
</body>
</html>
