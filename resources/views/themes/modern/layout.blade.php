<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ $resolvedTheme['theme_type'] ?? 'modern' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $pageTitle ?? ($resolvedTheme['theme_name'] ?? 'Modern') }}</title>
    @if (! empty($metaDescription))
        <meta name="description" content="{{ $metaDescription }}">
    @endif
    <link rel="stylesheet" href="{{ asset($resolvedTheme['stylesheet'] ?? 'css/themes/modern.css') }}">
    <style>{!! $resolvedTheme['inline_css'] ?? '' !!}</style>
</head>
<body class="theme-modern layout-{{ $resolvedTheme['layout']['layout_mode'] ?? 'fluid' }}" data-theme="{{ $resolvedTheme['theme_type'] ?? 'modern' }}">
    @yield('preview-bar')

    @include('themes.modern.components.navbar', [
        'brandName' => $brandName ?? ($website->website_name ?? ($resolvedTheme['theme_name'] ?? 'Modern')),
        'resolvedTheme' => $resolvedTheme,
        'website' => $website ?? null,
    ])

    <main>
        @yield('content')
    </main>

    @include('themes.modern.components.footer', [
        'brandName' => $brandName ?? ($website->website_name ?? ($resolvedTheme['theme_name'] ?? 'Modern')),
        'resolvedTheme' => $resolvedTheme,
    ])
</body>
</html>
