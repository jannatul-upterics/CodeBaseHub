@php
    $siteTitle = $section['site_title'] ?? ($website?->website_name ?? ($section['heading'] ?? 'Brand'));
    $navLinks = $section['nav_links'] ?? [];
    $logoPath = $section['logo'] ?? '';
    $customLogoUrl = ! empty($logoPath)
        ? (str_starts_with($logoPath, 'http') ? $logoPath : asset($logoPath))
        : ($resolvedTheme['branding']['logo_url'] ?? null);
@endphp

@include('themes.partials.navbar', [
    'brandName' => $siteTitle,
    'resolvedTheme' => $resolvedTheme,
    'website' => $website ?? null,
    'links' => $navLinks,
    'customLogoUrl' => $customLogoUrl,
    'customLogoPath' => $logoPath,
    'ctaText' => $section['button_text'] ?? null,
    'ctaUrl' => $section['button_url'] ?? '#contact',
    'sectionType' => $section['type'] ?? 'header',
    'navAriaLabel' => 'Section header navigation',
    'navInstanceId' => 'section-header',
])
