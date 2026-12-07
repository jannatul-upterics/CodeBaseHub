@php
    $themeType = $resolvedTheme['theme_type'] ?? 'modern';
    $layoutMode = $resolvedTheme['layout']['layout_mode'] ?? 'fluid';
    $buttonVariant = $resolvedTheme['components']['button_variant'] ?? 'solid';
    $buttonSize = $resolvedTheme['components']['button_size'] ?? 'md';
    $navbarBorderShadow = $resolvedTheme['navbar']['border_shadow'] ?? 'border';
    $mobileMenuStyle = $resolvedTheme['navbar']['mobile_menu_style'] ?? 'dropdown';
    $hasCustomBg = ! empty($resolvedTheme['background']['image_url']);
    $bodyClasses = implode(' ', array_filter([
        "theme-{$themeType}",
        "layout-{$layoutMode}",
        "btn-variant-{$buttonVariant}",
        "btn-size-{$buttonSize}",
        "nav-border-{$navbarBorderShadow}",
        "mobile-menu-{$mobileMenuStyle}",
        $hasCustomBg ? 'has-custom-bg' : null,
    ]));
@endphp
{{ $bodyClasses }}
