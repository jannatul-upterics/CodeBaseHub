<section class="cbh-section" id="sections" data-section-type="{{ $section['type'] ?? 'cards' }}">
    <div class="cbh-container">
        <div class="cbh-section-panel">
            @if (! empty($section['eyebrow']) || ! empty($section['name']))
                <span class="cbh-eyebrow">{{ $section['eyebrow'] ?? $section['name'] }}</span>
            @endif
            @if (! empty($section['heading']))
                <h2 style="font-size: 1.85rem; margin-bottom: 0.65rem;">{{ $section['heading'] }}</h2>
            @endif
            @if (! empty($section['subheading']) || ! empty($section['body']))
                <p style="color: var(--cbh-theme-muted); max-width: 680px; margin-bottom: 0;">{{ $section['subheading'] ?? $section['body'] }}</p>
            @endif

            @if (! empty($section['items']))
                <div class="cbh-cards-grid">
                    @foreach ($section['items'] as $item)
                        @include('themes.modern.components.card', ['item' => $item])
                    @endforeach
                </div>
            @endif

            @if (! empty($section['button_text']))
                <div style="margin-top: 1.5rem;">
                    @include('themes.modern.components.button', [
                        'href' => $section['button_url'] ?? '#',
                        'label' => $section['button_text'],
                        'variant' => 'primary',
                    ])
                </div>
            @endif
        </div>
    </div>
</section>
