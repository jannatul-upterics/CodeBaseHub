@php
    $navbar = $resolvedTheme['navbar'] ?? [];
    $navbarStyle = $navbar['style'] ?? ($resolvedTheme['layout']['navbar_style'] ?? 'sticky');
    $isSticky = (bool) ($navbar['sticky'] ?? ($navbarStyle === 'sticky'));
    $navbarPosition = $navbar['position'] ?? ($isSticky ? 'sticky' : 'static');
    $logoAlignment = $navbar['logo_alignment'] ?? 'left';
    $navAlignment = $navbar['nav_alignment'] ?? 'right';
    $mobileMenuStyle = $navbar['mobile_menu_style'] ?? 'dropdown';

    $logoUrl = $customLogoUrl ?? ($resolvedTheme['branding']['logo_url'] ?? null);
    if (empty($logoUrl) && ! empty($customLogoPath)) {
        $logoUrl = app(\App\Services\StyleResolverService::class)->resolvePublicAssetUrl((string) $customLogoPath);
    }

    $brandText = $brandName ?? ($website?->website_name ?? 'Website');
    $themeType = $resolvedTheme['theme_type'] ?? 'modern';
    $links = $links ?? [];
    $navId = 'cbh-mobile-nav-'.($navInstanceId ?? substr(md5((string) $brandText), 0, 6));
@endphp

<header class="cbh-navbar {{ $isSticky ? 'is-sticky' : '' }} {{ $navbarStyle === 'transparent' ? 'is-transparent' : '' }} nav-pos-{{ $navbarPosition }}"
        data-logo-align="{{ $logoAlignment }}"
        data-nav-align="{{ $navAlignment }}"
        data-mobile-menu="{{ $mobileMenuStyle }}"
        @if (! empty($sectionType)) data-section-type="{{ $sectionType }}" @endif>
    <div class="cbh-container cbh-navbar-inner cbh-logo-{{ $logoAlignment }} cbh-nav-{{ $navAlignment }}">
        <a href="{{ $brandHref ?? '#top' }}" class="cbh-brand">
            @if ($themeType === 'modern' && empty($logoUrl))
                <span class="cbh-brand-dot" aria-hidden="true"></span>
            @elseif ($themeType === 'gothic' && empty($logoUrl))
                <span class="cbh-brand-crest" aria-hidden="true"><span>✦</span></span>
            @endif
            @if (! empty($logoUrl))
                <img src="{{ $logoUrl }}" alt="{{ $brandText }}" class="cbh-brand-logo">
            @endif
            <span>{{ $brandText }}</span>
        </a>

        <button type="button"
                class="cbh-nav-toggle"
                aria-expanded="false"
                aria-controls="{{ $navId }}"
                aria-label="Toggle navigation menu"
                onclick="var nav=document.getElementById('{{ $navId }}'); if(nav){ var open=nav.classList.toggle('is-open'); this.setAttribute('aria-expanded', open ? 'true' : 'false'); }">
            <span class="cbh-nav-toggle-bar"></span>
            <span class="cbh-nav-toggle-bar"></span>
            <span class="cbh-nav-toggle-bar"></span>
        </button>

        <nav id="{{ $navId }}" class="cbh-nav-menu cbh-mobile-{{ $mobileMenuStyle }}" aria-label="{{ $navAriaLabel ?? 'Primary navigation' }}">
            <ul class="cbh-nav-links">
                @foreach ($links as $item)
                    @php
                        $href = (string) ($item['url'] ?? '#');
                        $label = (string) ($item['label'] ?? 'Link');
                        $trimmedPath = trim(parse_url($href, PHP_URL_PATH) ?? '', '/');
                        $isActive = $trimmedPath !== '' && (request()->is($trimmedPath) || request()->fullUrlIs($href));
                    @endphp
                    <li>
                        <a href="{{ $href }}"
                           class="{{ $isActive ? 'is-active' : '' }}"
                           @if ($isActive) aria-current="page" @endif>
                            {{ $label }}
                        </a>
                    </li>
                @endforeach
            </ul>
            @if (! empty($ctaText))
                <div class="cbh-nav-cta">
                    @include(($resolvedTheme['component_prefix'] ?? 'themes.modern.components').'.button', [
                        'href' => $ctaUrl ?? '#contact',
                        'label' => $ctaText,
                        'variant' => 'primary',
                    ])
                </div>
            @endif
        </nav>
    </div>
</header>
