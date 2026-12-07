@php
    $componentPrefix = $resolvedTheme['component_prefix'] ?? 'themes.modern.components';
    $items = $section['items'] ?? [];
@endphp

<section class="cbh-section" id="pricing" data-section-type="{{ $section['type'] ?? 'pricing' }}">
    <div class="cbh-container">
        <div class="cbh-section-panel">
            @if (! empty($section['eyebrow']) || ! empty($section['name']))
                <span class="cbh-eyebrow">{{ $section['eyebrow'] ?? $section['name'] }}</span>
            @endif
            @if (! empty($section['heading']))
                <h2 style="font-size: 1.85rem; margin-bottom: 0.65rem;">{{ $section['heading'] }}</h2>
            @endif

            @if (! empty($items))
                <div class="cbh-cards-grid">
                    @foreach ($items as $plan)
                        <article class="cbh-card {{ ! empty($plan['highlighted']) ? 'cbh-sec-card-featured' : '' }}">
                            @if (! empty($plan['badge']))
                                <span class="cbh-eyebrow" style="margin-bottom: 0.35rem;">{{ $plan['badge'] }}</span>
                            @endif
                            <h3 class="cbh-card-title">{{ $plan['name'] ?: $plan['title'] }}</h3>
                            @if (! empty($plan['price']))
                                <div class="cbh-sec-price">
                                    {{ $plan['price'] }}
                                    @if (! empty($plan['billing_period']))
                                        <span style="font-size: 0.85rem; font-weight: 400; color: var(--cbh-theme-muted);">/ {{ $plan['billing_period'] }}</span>
                                    @endif
                                </div>
                            @endif
                            @if (! empty($plan['description']))
                                <p class="cbh-card-text">{{ $plan['description'] }}</p>
                            @endif
                            @if (! empty($plan['features']))
                                <ul class="cbh-sec-list">
                                    @foreach ($plan['features'] as $feat)
                                        <li>{{ $feat }}</li>
                                    @endforeach
                                </ul>
                            @endif
                            @if (! empty($plan['button_text']))
                                <div style="margin-top: 1rem;">
                                    @include($componentPrefix.'.button', [
                                        'href' => $plan['button_url'] ?? '#',
                                        'label' => $plan['button_text'],
                                        'variant' => ! empty($plan['highlighted']) ? 'primary' : 'secondary',
                                    ])
                                </div>
                            @endif
                        </article>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</section>
