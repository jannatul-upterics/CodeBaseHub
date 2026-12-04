@php
    $navbarStyle = $resolvedTheme['layout']['navbar_style'] ?? 'standard';
    $logo = $resolvedTheme['logo'] ?? '';
@endphp
<header class="cbh-navbar {{ $navbarStyle === 'sticky' ? 'is-sticky' : '' }}">
    <div class="cbh-container cbh-navbar-inner">
        <a href="#top" class="cbh-brand">
            @if ($logo !== '')
                <img src="{{ asset($logo) }}" alt="{{ $brandName }}" style="max-height: 28px; vertical-align: middle; margin-right: 0.45rem;">
            @endif
            <span>{{ $brandName }}</span>
        </a>
        <nav aria-label="Primary navigation">
            <ul class="cbh-nav-links">
                <li><a href="#overview">Atelier</a></li>
                <li><a href="#sections">Curated</a></li>
                <li><a href="#contact">Inquire</a></li>
            </ul>
        </nav>
    </div>
</header>
