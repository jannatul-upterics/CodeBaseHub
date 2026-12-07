<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ $resolvedTheme['theme_type'] ?? 'modern' }}">
<head>
    @include('templates.shared.head')
</head>
<body class="@include('themes.partials.body-classes')"
      data-theme="{{ $resolvedTheme['theme_type'] ?? 'modern' }}"
      data-template="templates.agency.layout">
    @if (! empty($resolvedTheme['background']['image_url']))
        <div class="cbh-bg-overlay" aria-hidden="true"></div>
    @endif
    @yield('preview-bar')

    @include('templates.shared.header')

    <div class="cbh-container">
        <div class="cbh-tpl-agency-shell">
            <aside class="cbh-tpl-agency-rail" aria-label="Page summary">
                <span class="cbh-eyebrow">{{ $template->template_name ?? 'Agency' }}</span>
                <h2 style="font-size: 1.25rem; margin-bottom: 0.5rem;">{{ $brandName ?? ($website?->website_name ?? 'Studio') }}</h2>
                @if (! empty($website?->description ?? ($template?->description ?? null)))
                    <p style="font-size: 0.9rem; color: var(--cbh-theme-muted); margin-bottom: 1rem;">
                        {{ $website?->description ?? $template?->description }}
                    </p>
                @endif
                @if (! empty($normalizedSections))
                    <ul style="list-style: none; padding: 0; margin: 0; font-size: 0.85rem; display: flex; flex-direction: column; gap: 0.45rem;">
                        @foreach ($normalizedSections as $sec)
                            <li style="border-bottom: 1px solid var(--cbh-theme-border); padding-bottom: 0.35rem;">
                                {{ $sec['name'] }}
                            </li>
                        @endforeach
                    </ul>
                @endif
            </aside>
            <main class="cbh-tpl-agency-main" id="top">
                @yield('content')
            </main>
        </div>
    </div>

    @include('templates.shared.footer')
</body>
</html>
