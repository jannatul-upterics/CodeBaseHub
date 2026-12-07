@php
    $componentPrefix = $resolvedTheme['component_prefix'] ?? 'themes.modern.components';
    $bgStyle = $section['background_style'] ?? 'surface';
    $bgClass = in_array($bgStyle, ['accent', 'subtle', 'dark'], true) ? 'cbh-sec-bg-'.$bgStyle : '';
@endphp

<section class="cbh-section" id="cta" data-section-type="{{ $section['type'] ?? 'cta' }}">
    <div class="cbh-container">
        <div class="cbh-section-panel {{ $bgClass }} cbh-sec-align-center">
            @if (! empty($section['eyebrow']) || ! empty($section['name']))
                <span class="cbh-eyebrow">{{ $section['eyebrow'] ?? $section['name'] }}</span>
            @endif
            @if (! empty($section['heading']))
                <h2 style="font-size: 2rem; margin-bottom: 0.75rem;">{{ $section['heading'] }}</h2>
            @endif
            @if (! empty($section['body']))
                <p style="max-width: 640px; margin: 0 auto 1.5rem; color: var(--cbh-theme-muted);">{{ strip_tags($section['body']) }}</p>
            @endif
            @if (! empty($section['button_text']))
                @include($componentPrefix.'.button', [
                    'href' => $section['button_url'] ?? '#',
                    'label' => $section['button_text'],
                    'variant' => 'primary',
                ])
            @endif
        </div>
    </div>
</section>
