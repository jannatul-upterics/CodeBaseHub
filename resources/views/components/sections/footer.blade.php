@php
    $brandLabel = $website?->website_name ?? 'Website';
    $sectionLogo = $section['logo'] ?? '';
    $logoUrl = ! empty($sectionLogo)
        ? (str_starts_with($sectionLogo, 'http') ? $sectionLogo : asset($sectionLogo))
        : ($resolvedTheme['branding']['logo_url'] ?? null);
    $navLinks = $section['nav_links'] ?? [];
    $socialLinks = $section['social_links'] ?? [];
@endphp

<section class="cbh-footer" id="section-footer" data-section-type="{{ $section['type'] ?? 'footer' }}" style="margin-top: 2rem;">
    <div class="cbh-container" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 2rem; text-align: left;">
        <div>
            @if (! empty($logoUrl))
                <img src="{{ $logoUrl }}" alt="{{ $brandLabel }}" style="max-height: 30px; margin-bottom: 0.65rem;">
            @endif
            <div style="font-family: var(--cbh-theme-font-heading); font-weight: 700; color: var(--cbh-theme-text); margin-bottom: 0.5rem;">
                {{ $brandLabel }}
            </div>
            @if (! empty($section['body']))
                <p style="margin: 0; color: var(--cbh-theme-muted); font-size: 0.9rem;">{{ strip_tags($section['body']) }}</p>
            @endif
        </div>

        @if (! empty($navLinks))
            <div>
                <div style="font-weight: 700; margin-bottom: 0.5rem; color: var(--cbh-theme-text);">Navigation</div>
                <ul style="list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 0.35rem;">
                    @foreach ($navLinks as $link)
                        <li><a href="{{ $link['url'] }}" style="color: var(--cbh-theme-muted); text-decoration: none;">{{ $link['label'] }}</a></li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if (! empty($section['email']) || ! empty($section['phone']) || ! empty($section['address']) || ! empty($socialLinks))
            <div>
                <div style="font-weight: 700; margin-bottom: 0.5rem; color: var(--cbh-theme-text);">Connect</div>
                @if (! empty($section['email']))
                    <div>{{ $section['email'] }}</div>
                @endif
                @if (! empty($section['phone']))
                    <div>{{ $section['phone'] }}</div>
                @endif
                @if (! empty($section['address']))
                    <div>{{ $section['address'] }}</div>
                @endif
                @if (! empty($socialLinks))
                    <div style="display: flex; gap: 0.75rem; flex-wrap: wrap; margin-top: 0.5rem;">
                        @foreach ($socialLinks as $social)
                            <a href="{{ $social['url'] }}" style="color: var(--cbh-theme-primary); text-decoration: none; font-weight: 600;">
                                {{ $social['platform'] }}
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif
    </div>
    @if (! empty($section['copyright_text']))
        <div class="cbh-container" style="margin-top: 1.5rem; padding-top: 1rem; border-top: 1px solid var(--cbh-theme-border); font-size: 0.85rem; color: var(--cbh-theme-muted);">
            {{ $section['copyright_text'] }}
        </div>
    @endif
</section>
