@php
    $items = $section['items'] ?? [];
    $styleResolver = app(\App\Services\StyleResolverService::class);
@endphp

<section class="cbh-section" id="services" data-section-type="{{ $section['type'] ?? 'services' }}">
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
                                     style="max-height: 180px; margin-bottom: 1rem;">
                            @elseif (! empty($item['icon']))
                                <div style="color: var(--cbh-theme-accent); font-size: 1.35rem; margin-bottom: 0.5rem;">
                                    <i class="bi {{ $item['icon'] }}"></i>
                                </div>
                            @endif
                            <h3 class="cbh-card-title">{{ $item['title'] }}</h3>
                            @if (! empty($item['description']))
                                <p class="cbh-card-text">{{ $item['description'] }}</p>
                            @endif
                            @if (! empty($item['link_url']))
                                <div style="margin-top: 0.85rem;">
                                    <a href="{{ $item['link_url'] }}" style="color: var(--cbh-theme-primary); font-weight: 600; text-decoration: none; font-size: 0.88rem;">
                                        Learn More &rarr;
                                    </a>
                                </div>
                            @endif
                        </article>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</section>
