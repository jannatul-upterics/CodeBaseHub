<section class="cbh-section" data-section-type="{{ $section['type'] ?? 'fallback' }}">
    <div class="cbh-container">
        <div class="cbh-section-panel">
            @if (! empty($section['name']))
                <span class="cbh-eyebrow">{{ $section['name'] }}</span>
            @endif
            @if (! empty($section['heading']))
                <h2 style="font-size: 1.75rem; margin-bottom: 0.65rem;">{{ $section['heading'] }}</h2>
            @endif
            @if (! empty($section['body']))
                <p style="color: var(--cbh-theme-muted);">{{ strip_tags($section['body']) }}</p>
            @endif
        </div>
    </div>
</section>
