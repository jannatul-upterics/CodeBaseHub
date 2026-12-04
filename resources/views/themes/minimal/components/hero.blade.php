<section class="cbh-hero" id="overview" data-section-type="{{ $section['type'] ?? 'hero' }}">
    <div class="cbh-container">
        <span class="cbh-eyebrow">01 / {{ strtoupper($section['eyebrow'] ?? ($section['name'] ?? 'OVERVIEW')) }}</span>
        <h1 class="cbh-hero-title">{{ $section['heading'] ?? 'Essential Form. Zero Noise.' }}</h1>
        @if (! empty($section['subheading']) || ! empty($section['body']))
            <p class="cbh-hero-subtitle">{{ $section['subheading'] ?? $section['body'] }}</p>
        @endif
        @if (! empty($section['subheading']) && ! empty($section['body']))
            <p class="cbh-hero-subtitle" style="font-size: 0.95rem;">{{ $section['body'] }}</p>
        @endif
        <div style="display: flex; gap: 0.75rem; flex-wrap: wrap;">
            @if (! empty($section['button_text']))
                @include('themes.minimal.components.button', [
                    'href' => $section['button_url'] ?? '#',
                    'label' => $section['button_text'],
                    'variant' => 'primary',
                ])
            @endif
            @if (! empty($section['secondary_button_text']))
                @include('themes.minimal.components.button', [
                    'href' => $section['secondary_button_url'] ?? '#',
                    'label' => $section['secondary_button_text'],
                    'variant' => 'secondary',
                ])
            @endif
        </div>
    </div>
</section>
