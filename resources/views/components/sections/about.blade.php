@php
    $componentPrefix = $resolvedTheme['component_prefix'] ?? 'themes.modern.components';
    $image = app(\App\Services\StyleResolverService::class)->resolvePublicAssetUrl($section['image'] ?? null);
@endphp

<section class="cbh-section" id="about" data-section-type="{{ $section['type'] ?? 'about' }}">
    <div class="cbh-container">
        <div class="cbh-section-panel">
            <div class="{{ ! empty($image) ? 'cbh-sec-split' : '' }}">
                <div>
                    @if (! empty($section['eyebrow']) || ! empty($section['name']))
                        <span class="cbh-eyebrow">{{ $section['eyebrow'] ?? $section['name'] }}</span>
                    @endif
                    @if (! empty($section['heading']))
                        <h2 style="font-size: 1.9rem; margin-bottom: 0.75rem;">{{ $section['heading'] }}</h2>
                    @endif
                    @if (! empty($section['body']))
                        <p style="color: var(--cbh-theme-muted); margin-bottom: 1rem;">{{ strip_tags($section['body']) }}</p>
                    @endif
                    @if (! empty($section['additional_content']))
                        <p style="color: var(--cbh-theme-muted); margin-bottom: 1.25rem;">{{ $section['additional_content'] }}</p>
                    @endif
                    @if (! empty($section['button_text']))
                        @include($componentPrefix.'.button', [
                            'href' => $section['button_url'] ?? '#',
                            'label' => $section['button_text'],
                            'variant' => 'primary',
                        ])
                    @endif
                </div>
                @if (! empty($image))
                    <div>
                        <img src="{{ $image }}"
                             alt="{{ $section['heading'] ?? 'About section image' }}"
                             class="cbh-sec-media">
                    </div>
                @endif
            </div>
        </div>
    </div>
</section>
