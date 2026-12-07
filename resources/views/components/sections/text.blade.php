@php
    $alignment = $section['alignment'] ?? 'left';
    $alignClass = $alignment === 'center' ? 'cbh-sec-align-center' : ($alignment === 'right' ? 'cbh-sec-align-right' : '');
    $bgStyle = $section['background_style'] ?? 'surface';
    $bgClass = in_array($bgStyle, ['accent', 'subtle', 'dark'], true) ? 'cbh-sec-bg-'.$bgStyle : '';
@endphp

<section class="cbh-section" id="editorial" data-section-type="{{ $section['type'] ?? 'text' }}">
    <div class="cbh-container">
        <div class="cbh-section-panel {{ $alignClass }} {{ $bgClass }}">
            @if (! empty($section['eyebrow']) || ! empty($section['name']))
                <span class="cbh-eyebrow">{{ $section['eyebrow'] ?? $section['name'] }}</span>
            @endif
            @if (! empty($section['heading']))
                <h2 style="font-size: 1.85rem; margin-bottom: 0.85rem;">{{ $section['heading'] }}</h2>
            @endif
            @if (! empty($section['safe_body_html']))
                <div class="cbh-sec-richtext" style="color: var(--cbh-theme-muted);">
                    {!! $section['safe_body_html'] !!}
                </div>
            @endif
        </div>
    </div>
</section>
