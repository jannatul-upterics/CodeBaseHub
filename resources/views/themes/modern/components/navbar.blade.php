@php
    $navbarStyle = $resolvedTheme['layout']['navbar_style'] ?? 'sticky';
    $logo = $resolvedTheme['logo'] ?? '';
@endphp
<header class="cbh-navbar {{ $navbarStyle === 'sticky' ? 'is-sticky' : '' }}">
    <div class="cbh-container cbh-navbar-inner">
        <a href="#top" class="cbh-brand">
            <span class="cbh-brand-dot"></span>
            @if ($logo !== '')
                <img src="{{ asset($logo) }}" alt="{{ $brandName }}" style="max-height: 28px;">
            @endif
            <span>{{ $brandName }}</span>
        </a>
        <nav aria-label="Primary navigation">
            <ul class="cbh-nav-links">
                <li><a href="#overview">Platform</a></li>
                <li><a href="#sections">Features</a></li>
                <li><a href="#contact">Get Started</a></li>
            </ul>
        </nav>
    </div>
</header>
