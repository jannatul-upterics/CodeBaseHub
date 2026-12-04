@extends($resolvedTheme['layout_view'], [
    'resolvedTheme' => $resolvedTheme,
    'pageTitle' => $theme->theme_name.' — Live Theme Preview',
    'metaDescription' => $theme->description ?? 'Live design system preview',
    'brandName' => $theme->theme_name,
    'website' => null,
])

@section('preview-bar')
    <div style="background: #0f172a; color: #f8fafc; padding: 0.65rem 1.25rem; border-bottom: 1px solid rgba(255,255,255,0.14); font-family: system-ui, sans-serif; font-size: 0.85rem;">
        <div style="max-width: 1200px; margin: 0 auto; display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap;">
            <div style="display: flex; align-items: center; gap: 0.75rem; flex-wrap: wrap;">
                <span style="font-weight: 700;">{{ $theme->theme_name }}</span>
                <span style="padding: 0.15rem 0.55rem; border-radius: 999px; background: rgba(255,255,255,0.12); font-size: 0.75rem; text-transform: uppercase;">
                    {{ $resolvedTheme['theme_type'] }} theme
                </span>
                <span style="opacity: 0.75;">Palettes:</span>
                @foreach ($resolvedTheme['palettes'] as $key => $paletteOption)
                    <a href="{{ route('themes.preview', ['theme' => $theme, 'palette' => $key]) }}"
                       style="display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.2rem 0.6rem; border-radius: 999px; text-decoration: none; color: #f8fafc; font-size: 0.78rem; border: 1px solid {{ $resolvedTheme['palette_key'] === $key ? '#38bdf8' : 'rgba(255,255,255,0.2)' }}; background: {{ $resolvedTheme['palette_key'] === $key ? 'rgba(56,189,248,0.18)' : 'transparent' }};">
                        <span style="width: 10px; height: 10px; border-radius: 50%; background: {{ $paletteOption['primary'] }}; display: inline-block;"></span>
                        {{ $paletteOption['label'] ?? ucfirst(str_replace('-', ' ', $key)) }}
                    </a>
                @endforeach
            </div>
            <div style="display: flex; align-items: center; gap: 0.75rem;">
                <a href="{{ route('themes.edit', $theme) }}" style="color: #93c5fd; text-decoration: none;">Edit Tokens</a>
                <a href="{{ route('themes.show', $theme) }}" style="color: #f8fafc; text-decoration: none; padding: 0.25rem 0.7rem; border: 1px solid rgba(255,255,255,0.25); border-radius: 6px;">Back to Theme</a>
            </div>
        </div>
    </div>
@endsection

@section('content')
    @php
        $componentPrefix = $resolvedTheme['component_prefix'];
    @endphp

    @foreach ($sampleSections as $section)
        @php
            $component = in_array($section['component'], ['hero', 'cards', 'section'], true)
                ? $section['component']
                : 'section';
        @endphp
        @include($componentPrefix.'.'.$component, ['section' => $section])
    @endforeach

    <section class="cbh-section" aria-label="Typography Specimen">
        <div class="cbh-container">
            <div class="cbh-section-panel">
                <span class="cbh-eyebrow">Design System</span>
                <h2 style="margin-bottom: 0.75rem;">Typography Specimen &amp; Token Summary</h2>
                <p style="color: var(--cbh-theme-muted); margin-bottom: 1.25rem;">
                    Heading font: <strong>{{ $resolvedTheme['typography']['heading_font'] ?? 'System' }}</strong>
                    · Body font: <strong>{{ $resolvedTheme['typography']['body_font'] ?? 'System' }}</strong>
                    · Primary: <code>{{ $resolvedTheme['palette']['primary'] }}</code>
                    · Accent: <code>{{ $resolvedTheme['palette']['accent'] }}</code>
                </p>
                <div style="display: flex; gap: 0.75rem; flex-wrap: wrap;">
                    @include($componentPrefix.'.button', ['href' => '#overview', 'label' => 'Primary Action', 'variant' => 'primary'])
                    @include($componentPrefix.'.button', ['href' => '#sections', 'label' => 'Secondary Action', 'variant' => 'secondary'])
                </div>
            </div>
        </div>
    </section>
@endsection
