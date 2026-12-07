@php
    $items = $section['items'] ?? [];
    $styleResolver = app(\App\Services\StyleResolverService::class);
@endphp

<section class="cbh-section" id="testimonials" data-section-type="{{ $section['type'] ?? 'testimonials' }}">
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
                    @foreach ($items as $item)
                        <article class="cbh-card">
                            <div style="color: var(--cbh-theme-accent); margin-bottom: 0.65rem; font-size: 0.9rem;" aria-label="Rating {{ $item['rating'] ?? 5 }} out of 5">
                                {{ str_repeat('★', (int) ($item['rating'] ?? 5)) }}{{ str_repeat('☆', max(0, 5 - (int) ($item['rating'] ?? 5))) }}
                            </div>
                            <blockquote style="margin: 0 0 1rem; color: var(--cbh-theme-text); font-style: italic;">
                                &ldquo;{{ $item['description'] }}&rdquo;
                            </blockquote>
                            <div style="display: flex; align-items: center; gap: 0.75rem;">
                                @php($avatarUrl = $styleResolver->resolvePublicAssetUrl($item['image'] ?? null))
                                @if (! empty($avatarUrl))
                                    <img src="{{ $avatarUrl }}"
                                         alt="{{ $item['name'] }}"
                                         style="width: 42px; height: 42px; border-radius: 50%; object-fit: cover;">
                                @endif
                                <div>
                                    <div class="cbh-card-title" style="margin-bottom: 0.1rem; font-size: 1rem;">{{ $item['name'] ?: $item['title'] }}</div>
                                    @if (! empty($item['designation'] ?? $item['meta']))
                                        <div style="font-size: 0.82rem; color: var(--cbh-theme-muted);">{{ $item['designation'] ?? $item['meta'] }}</div>
                                    @endif
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</section>
