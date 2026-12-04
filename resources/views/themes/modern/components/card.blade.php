<article class="cbh-card">
    @if (! empty($item['badge']))
        <span class="cbh-card-badge">{{ $item['badge'] }}</span>
    @endif
    <h3 class="cbh-card-title">{{ $item['title'] ?? '' }}</h3>
    @if (! empty($item['description']))
        <p class="cbh-card-text">{{ $item['description'] }}</p>
    @endif
    @if (! empty($item['meta']))
        <p class="cbh-card-text" style="margin-top: 0.75rem; font-size: 0.82rem; font-weight: 600; color: var(--cbh-theme-primary);">{{ $item['meta'] }}</p>
    @endif
</article>
