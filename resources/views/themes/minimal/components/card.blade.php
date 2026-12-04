<article class="cbh-card">
    @if (! empty($item['badge']))
        <span class="cbh-eyebrow" style="margin-bottom: 0.35rem;">{{ $item['badge'] }}</span>
    @endif
    <h3 class="cbh-card-title">{{ $item['title'] ?? '' }}</h3>
    @if (! empty($item['description']))
        <p class="cbh-card-text">{{ $item['description'] }}</p>
    @endif
    @if (! empty($item['meta']))
        <p class="cbh-card-text" style="margin-top: 0.65rem; font-family: ui-monospace, monospace; font-size: 0.8rem;">{{ $item['meta'] }}</p>
    @endif
</article>
