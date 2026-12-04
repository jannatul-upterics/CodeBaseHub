<section class="cbh-section" id="sections" data-section-type="{{ $section['type'] ?? 'cards' }}">
    <div class="cbh-container">
        <span class="cbh-eyebrow">{{ strtoupper($section['eyebrow'] ?? ($section['name'] ?? 'GRID')) }}</span>
        @if (! empty($section['heading']))
            <h2 style="font-size: 1.65rem; margin-bottom: 0.5rem;">{{ $section['heading'] }}</h2>
        @endif
        @if (! empty($section['subheading']) || ! empty($section['body']))
            <p style="color: var(--cbh-theme-muted); max-width: 620px; margin-bottom: 0;">{{ $section['subheading'] ?? $section['body'] }}</p>
        @endif

        @if (! empty($section['items']))
            <div class="cbh-cards-grid">
                @foreach ($section['items'] as $item)
                    @include('themes.minimal.components.card', ['item' => $item])
                @endforeach
            </div>
        @endif

        @if (! empty($section['button_text']))
            <div style="margin-top: 1.5rem;">
                @include('themes.minimal.components.button', [
                    'href' => $section['button_url'] ?? '#',
                    'label' => $section['button_text'],
                    'variant' => 'primary',
                ])
            </div>
        @endif
    </div>
</section>
