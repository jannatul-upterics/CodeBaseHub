<section class="cbh-hero" id="overview" data-section-type="{{ $section['type'] ?? 'hero' }}">
    <div class="cbh-container">
        <div class="cbh-hero-split">
            <div>
                <span class="cbh-eyebrow">{{ $section['eyebrow'] ?? ($section['name'] ?? 'Modern Platform') }}</span>
                <h1 class="cbh-hero-title">{{ $section['heading'] ?? 'Built for Speed & Clarity' }}</h1>
                @if (! empty($section['subheading']) || ! empty($section['body']))
                    <p class="cbh-hero-subtitle">{{ $section['subheading'] ?? $section['body'] }}</p>
                @endif
                <div style="display: flex; gap: 0.85rem; flex-wrap: wrap;">
                    @if (! empty($section['button_text']))
                        @include('themes.modern.components.button', [
                            'href' => $section['button_url'] ?? '#',
                            'label' => $section['button_text'],
                            'variant' => 'primary',
                        ])
                    @endif
                    @if (! empty($section['secondary_button_text']))
                        @include('themes.modern.components.button', [
                            'href' => $section['secondary_button_url'] ?? '#',
                            'label' => $section['secondary_button_text'],
                            'variant' => 'secondary',
                        ])
                    @endif
                </div>
            </div>
            <div class="cbh-hero-visual">
                <div style="font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.1em; opacity: 0.85; margin-bottom: 0.75rem;">
                    Design Token Engine
                </div>
                <div style="font-size: 1.4rem; font-weight: 700; margin-bottom: 0.65rem;">
                    {{ $section['name'] ?? 'Modular Grid System' }}
                </div>
                <p style="margin: 0; font-size: 0.95rem; opacity: 0.92;">
                    {{ $section['body'] ?? 'Balanced spacing, accessible contrast ratios, and structured components ready for multi-tenant scale.' }}
                </p>
            </div>
        </div>
    </div>
</section>
