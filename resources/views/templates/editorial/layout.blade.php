<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ $resolvedTheme['theme_type'] ?? 'modern' }}">
<head>
    @include('templates.shared.head')
</head>
<body class="@include('themes.partials.body-classes')"
      data-theme="{{ $resolvedTheme['theme_type'] ?? 'modern' }}"
      data-template="templates.editorial.layout">
    @if (! empty($resolvedTheme['background']['image_url']))
        <div class="cbh-bg-overlay" aria-hidden="true"></div>
    @endif
    @yield('preview-bar')

    @include('templates.shared.header')

    <div class="cbh-container">
        <div class="cbh-tpl-editorial-shell">
            <main class="cbh-tpl-editorial-main" id="top">
                @yield('content')
            </main>
            <aside class="cbh-tpl-editorial-aside" aria-label="Document index">
                <span class="cbh-eyebrow">Overview</span>
                <h2 style="font-size: 1.15rem; margin-bottom: 0.5rem;">{{ $pageTitle ?? ($brandName ?? 'Publication') }}</h2>
                @if (! empty($metaDescription))
                    <p style="font-size: 0.88rem; color: var(--cbh-theme-muted);">{{ $metaDescription }}</p>
                @endif
            </aside>
        </div>
    </div>

    @include('templates.shared.footer')
</body>
</html>
