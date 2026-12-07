@php
    $componentPrefix = $resolvedTheme['component_prefix'] ?? 'themes.modern.components';
    $styleResolver = app(\App\Services\StyleResolverService::class);
    $alignment = $section['alignment'] ?? 'left';
    $bgImage = $styleResolver->resolvePublicAssetUrl($section['background_image'] ?? null);
    $heroImage = $styleResolver->resolvePublicAssetUrl($section['image'] ?? null);
    $alignClass = $alignment === 'center' ? 'cbh-sec-align-center' : ($alignment === 'right' ? 'cbh-sec-align-right' : '');
@endphp

<section class="cbh-hero {{ $alignClass }}"
         data-section-type="{{ $section['type'] ?? 'hero' }}"
         @if (! empty($bgImage))
             style="background-image: linear-gradient(rgba(15, 23, 42, 0.58), rgba(15, 23, 42, 0.58)), url('{{ e($bgImage) }}'); background-size: cover; background-position: center; color: #ffffff;"
         @endif>
    <div class="cbh-container">
        <div class="{{ ! empty($heroImage) ? 'cbh-sec-split' : '' }}">
            <div>
                @if (! empty($section['eyebrow']) || ! empty($section['name']))
                    <span class="cbh-eyebrow">{{ $section['eyebrow'] ?? $section['name'] }}</span>
                @endif
                <h1 class="cbh-hero-title">{{ $section['heading'] ?? ($website?->website_name ?? 'Welcome') }}</h1>
                @if (! empty($section['subheading']))
                    <p class="cbh-hero-subtitle">{{ $section['subheading'] }}</p>
                @endif
                @if (! empty($section['body']))
                    <p class="cbh-hero-subtitle" style="font-size: 1rem;">{{ strip_tags($section['body']) }}</p>
                @endif
                <div style="display: flex; gap: 0.85rem; flex-wrap: wrap; {{ $alignment === 'center' ? 'justify-content: center;' : ($alignment === 'right' ? 'justify-content: flex-end;' : '') }}">
                    @if (! empty($section['button_text']))
                        @include($componentPrefix.'.button', [
                            'href' => $section['button_url'] ?? '#',
                            'label' => $section['button_text'],
                            'variant' => 'primary',
                        ])
                    @endif
                    @if (! empty($section['secondary_button_text']))
                        @include($componentPrefix.'.button', [
                            'href' => $section['secondary_button_url'] ?? '#',
                            'label' => $section['secondary_button_text'],
                            'variant' => 'secondary',
                        ])
                    @endif
                </div>
            </div>
            @if (! empty($heroImage))
                <div>
                    <img src="{{ $heroImage }}"
                         alt="{{ $section['heading'] ?? ($website?->website_name ?? 'Hero visual') }}"
                         class="cbh-sec-media">
                </div>
            @endif
        </div>
    </div>
</section>
