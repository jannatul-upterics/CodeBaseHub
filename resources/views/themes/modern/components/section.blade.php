<section class="cbh-section" id="sections" data-section-type="{{ $section['type'] ?? 'content' }}">
    <div class="cbh-container">
        <div class="cbh-section-panel">
            @if (! empty($section['eyebrow']) || ! empty($section['name']))
                <span class="cbh-eyebrow">{{ $section['eyebrow'] ?? $section['name'] }}</span>
            @endif
            @if (! empty($section['heading']))
                <h2 style="font-size: 1.85rem; margin-bottom: 0.65rem;">{{ $section['heading'] }}</h2>
            @endif
            @if (! empty($section['subheading']))
                <p style="color: var(--cbh-theme-primary); font-weight: 500; margin-bottom: 0.75rem;">{{ $section['subheading'] }}</p>
            @endif
            @if (! empty($section['body']))
                <p style="color: var(--cbh-theme-muted); margin-bottom: 1.25rem;">{{ $section['body'] }}</p>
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
