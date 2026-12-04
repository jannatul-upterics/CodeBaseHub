<article class="cbh-card">
    @if (! empty($item['badge']))
        <span class="cbh-eyebrow" style="margin-bottom: 0.4rem;">{{ $item['badge'] }}</span>
    @endif
    <h3 class="cbh-card-title">{{ $item['title'] ?? '' }}</h3>
    @if (! empty($item['description']))
        <p class="cbh-card-text">{{ $item['description'] }}</p>
    @endif
    @if (! empty($item['meta']))
        <p class="cbh-card-text" style="margin-top: 0.85rem; font-size: 0.85rem; color: var(--cbh-theme-accent);">{{ $item['meta'] }}</p>
    @endif
</article>
