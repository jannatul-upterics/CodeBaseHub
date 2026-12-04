<section class="cbh-hero" id="overview" data-section-type="{{ $section['type'] ?? 'hero' }}">
    <div class="cbh-container">
        <div class="cbh-hero-editorial">
            <span class="cbh-eyebrow">{{ $section['eyebrow'] ?? ($section['name'] ?? 'Maison Atelier') }}</span>
            <h1 class="cbh-hero-title">{{ $section['heading'] ?? 'Quiet Luxury & Timeless Craft' }}</h1>
            <div class="cbh-flourish"></div>
            @if (! empty($section['subheading']) || ! empty($section['body']))
                <p class="cbh-hero-subtitle">{{ $section['subheading'] ?? $section['body'] }}</p>
            @endif
            @if (! empty($section['subheading']) && ! empty($section['body']))
                <p class="cbh-hero-subtitle" style="font-size: 1rem;">{{ $section['body'] }}</p>
            @endif
            <div style="display: flex; gap: 1rem; justify-content: center; flex-wrap: wrap;">
                @if (! empty($section['button_text']))
                    @include('themes.elegant.components.button', [
                        'href' => $section['button_url'] ?? '#',
                        'label' => $section['button_text'],
                        'variant' => 'primary',
                    ])
                @endif
                @if (! empty($section['secondary_button_text']))
                    @include('themes.elegant.components.button', [
                        'href' => $section['secondary_button_url'] ?? '#',
                        'label' => $section['secondary_button_text'],
                        'variant' => 'secondary',
                    ])
                @endif
            </div>
        </div>
    </div>
</section>
