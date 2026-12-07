@php
    $themeType = $resolvedTheme['theme_type'] ?? 'modern';
    $faviconUrl = $resolvedTheme['branding']['favicon_url'] ?? null;
    $googleFontsUrl = $resolvedTheme['typography']['google_fonts_url'] ?? null;
    $tokensCss = $resolvedTheme['tokens_css'] ?? ($resolvedTheme['inline_css'] ?? '');
    $customCss = $resolvedTheme['custom_css'] ?? '';
@endphp
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $pageTitle ?? ($brandName ?? ($resolvedTheme['theme_name'] ?? 'CodeBaseHub')) }}</title>
@if (! empty($metaDescription))
    <meta name="description" content="{{ $metaDescription }}">
@endif
@if (! empty($metaRobots))
    <meta name="robots" content="{{ $metaRobots }}">
@endif
@if (! empty($canonicalUrl))
    <link rel="canonical" href="{{ $canonicalUrl }}">
@endif
<meta property="og:type" content="website">
<meta property="og:title" content="{{ $ogTitle ?? ($pageTitle ?? ($brandName ?? ($resolvedTheme['theme_name'] ?? 'CodeBaseHub'))) }}">
@if (! empty($ogDescription ?? $metaDescription ?? null))
    <meta property="og:description" content="{{ $ogDescription ?? $metaDescription }}">
@endif
@if (! empty($ogUrl ?? $canonicalUrl ?? null))
    <meta property="og:url" content="{{ $ogUrl ?? $canonicalUrl }}">
@endif
@if (! empty($ogImage))
    <meta property="og:image" content="{{ $ogImage }}">
@endif
@if (! empty($resolvedTheme['colors']['primary']))
    <meta name="theme-color" content="{{ $resolvedTheme['colors']['primary'] }}">
@endif
@if (! empty($faviconUrl))
    <link rel="icon" href="{{ $faviconUrl }}">
@endif
@if (! empty($googleFontsUrl))
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="{{ $googleFontsUrl }}">
@endif
<link rel="stylesheet" href="{{ asset($resolvedTheme['stylesheet'] ?? "css/themes/{$themeType}.css") }}">
<link rel="stylesheet" href="{{ asset('css/templates-layout.css') }}">
@if ($tokensCss !== '')
    <style id="cbh-theme-tokens">{!! $tokensCss !!}</style>
@endif
@if ($customCss !== '')
    <style id="cbh-custom-css">{!! $customCss !!}</style>
@endif
