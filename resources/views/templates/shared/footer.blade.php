@php
    $componentPrefix = $resolvedTheme['component_prefix'] ?? 'themes.modern.components';
    $brandLabel = $brandName ?? ($website?->website_name ?? 'Website');
@endphp

@include($componentPrefix.'.footer', [
    'brandName' => $brandLabel,
    'resolvedTheme' => $resolvedTheme,
])
