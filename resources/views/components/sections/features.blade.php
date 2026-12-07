@php
    $items = $section['items'] ?? [];
    $styleResolver = app(\App\Services\StyleResolverService::class);
@endphp

<section class="cbh-section" id="features" data-section-type="{{ $section['type'] ?? 'features' }}">
    <div class="cbh-container">
        <div class="cbh-section-panel">
            @if (! empty($section['eyebrow']) || ! empty($section['name']))
                <span class="cbh-eyebrow">{{ $section['eyebrow'] ?? $section['name'] }}</span>
            @endif
            @if (! empty($section['heading']))
                <h2 style="font-size: 1.85rem; margin-bottom: 0.65rem;">{{ $section['heading'] }}</h2>
            @endif
            @if (! empty($section['subheading']) || ! empty($section['body']))
                <p style="color: var(--cbh-theme-muted); max-width: 680px;">{{ $section['subheading'] ?? strip_tags((string) $section['body']) }}</p>
            @endif

            @if (! empty($items))
                <div class="cbh-cards-grid">
                    @foreach ($items as $item)
                        @php($itemImage = $styleResolver->resolvePublicAssetUrl($item['image'] ?? null))
                        <article class="cbh-card">
                            @if (! empty($itemImage))
                                <img src="{{ $itemImage }}"
                                     alt="{{ $item['title'] }}"
                                     class="cbh-sec-media"
                                     style="max-height: 160px; margin-bottom: 1rem;">
                            @elseif (! empty($item['icon']))
                                <div style="color: var(--cbh-theme-primary); font-size: 1.25rem; margin-bottom: 0.5rem;">
                                    <i class="bi {{ $item['icon'] }}"></i>
                                </div>
                            @elseif (! empty($item['badge']))
                                <span class="cbh-eyebrow" style="margin-bottom: 0.35rem;">{{ $item['badge'] }}</span>
                            @endif
                            <h3 class="cbh-card-title">{{ $item['title'] }}</h3>
                            @if (! empty($item['description']))
                                <p class="cbh-card-text">{{ $item['description'] }}</p>
                            @endif
                        </article>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</section>
