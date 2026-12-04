@php
    $navbarStyle = $resolvedTheme['layout']['navbar_style'] ?? 'sticky';
    $logo = $resolvedTheme['logo'] ?? '';
@endphp
<header class="cbh-navbar {{ $navbarStyle === 'sticky' ? 'is-sticky' : '' }}">
    <div class="cbh-container cbh-navbar-inner">
        <a href="#top" class="cbh-brand">
            <span class="cbh-brand-crest"><span>✦</span></span>
            @if ($logo !== '')
                <img src="{{ asset($logo) }}" alt="{{ $brandName }}" style="max-height: 30px;">
            @endif
            <span>{{ $brandName }}</span>
        </a>
        <nav aria-label="Primary navigation">
            <ul class="cbh-nav-links">
                <li><a href="#overview">Chronicle</a></li>
                <li><a href="#sections">Sanctuary</a></li>
                <li><a href="#contact">Invoke</a></li>
            </ul>
        </nav>
    </div>
</header>
