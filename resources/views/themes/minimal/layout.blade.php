<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ $resolvedTheme['theme_type'] ?? 'minimal' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $pageTitle ?? ($resolvedTheme['theme_name'] ?? 'Minimal') }}</title>
    @if (! empty($metaDescription))
        <meta name="description" content="{{ $metaDescription }}">
    @endif
    <link rel="stylesheet" href="{{ asset($resolvedTheme['stylesheet'] ?? 'css/themes/minimal.css') }}">
    <style>{!! $resolvedTheme['inline_css'] ?? '' !!}</style>
</head>
<body class="theme-minimal layout-{{ $resolvedTheme['layout']['layout_mode'] ?? 'narrow' }}" data-theme="{{ $resolvedTheme['theme_type'] ?? 'minimal' }}">
    @yield('preview-bar')

    @include('themes.minimal.components.navbar', [
        'brandName' => $brandName ?? ($website->website_name ?? ($resolvedTheme['theme_name'] ?? 'Minimal')),
        'resolvedTheme' => $resolvedTheme,
        'website' => $website ?? null,
    ])

    <main>
        @yield('content')
    </main>

    @include('themes.minimal.components.footer', [
        'brandName' => $brandName ?? ($website->website_name ?? ($resolvedTheme['theme_name'] ?? 'Minimal')),
        'resolvedTheme' => $resolvedTheme,
    ])
</body>
</html>
