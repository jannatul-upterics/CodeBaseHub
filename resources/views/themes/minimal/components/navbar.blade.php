@php
    $navbarStyle = $resolvedTheme['layout']['navbar_style'] ?? 'standard';
    $logo = $resolvedTheme['logo'] ?? '';
@endphp
<header class="cbh-navbar {{ $navbarStyle === 'sticky' ? 'is-sticky' : '' }}">
    <div class="cbh-container cbh-navbar-inner">
        <a href="#top" class="cbh-brand">
            @if ($logo !== '')
                <img src="{{ asset($logo) }}" alt="{{ $brandName }}" style="max-height: 24px; vertical-align: middle; margin-right: 0.4rem;">
            @endif
            <span>{{ $brandName }}</span>
        </a>
        <nav aria-label="Primary navigation">
            <ul class="cbh-nav-links">
                <li><a href="#overview">Index</a></li>
                <li><a href="#sections">Notes</a></li>
                <li><a href="#contact">Colophon</a></li>
            </ul>
        </nav>
    </div>
</header>
