<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ $resolvedTheme['theme_type'] ?? 'modern' }}">
<head>
    @include('templates.shared.head')
</head>
<body class="@include('themes.partials.body-classes')"
      data-theme="{{ $resolvedTheme['theme_type'] ?? 'modern' }}"
      data-template="templates.ecommerce.layout">
    @if (! empty($resolvedTheme['background']['image_url']))
        <div class="cbh-bg-overlay" aria-hidden="true"></div>
    @endif
    @yield('preview-bar')

    @include('templates.shared.header', [
        'topNotice' => ($website?->website_name) ? $website->website_name.' — Storefront' : 'Storefront Showcase',
    ])

    <main class="cbh-tpl-ecommerce-main" id="top">
        @yield('content')
    </main>

    @include('templates.shared.footer')
</body>
</html>
