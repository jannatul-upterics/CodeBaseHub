@php
    $hasHeaderSection = collect($normalizedSections ?? [])->contains(
        fn ($s): bool => (is_array($s) ? ($s['canonical_type'] ?? $s['type'] ?? '') : '') === 'header'
    );
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ $resolvedTheme['theme_type'] ?? 'elegant' }}">
<head>
    @include('themes.partials.head-assets')
</head>
<body class="@include('themes.partials.body-classes')" data-theme="{{ $resolvedTheme['theme_type'] ?? 'elegant' }}">
    @if (! empty($resolvedTheme['background']['image_url']))
        <div class="cbh-bg-overlay" aria-hidden="true"></div>
    @endif

    @yield('preview-bar')

    @if (! $hasHeaderSection)
        @include('themes.elegant.components.navbar', [
            'brandName' => $brandName ?? ($website->website_name ?? ($resolvedTheme['theme_name'] ?? 'Elegant')),
            'resolvedTheme' => $resolvedTheme,
            'website' => $website ?? null,
        ])
    @endif

    <main id="top">
        @yield('content')
    </main>

    @include('themes.elegant.components.footer', [
        'brandName' => $brandName ?? ($website->website_name ?? ($resolvedTheme['theme_name'] ?? 'Elegant')),
        'resolvedTheme' => $resolvedTheme,
    ])
</body>
</html>
