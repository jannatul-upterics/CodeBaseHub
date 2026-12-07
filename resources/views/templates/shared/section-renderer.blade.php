@include('themes.partials.page-content', [
    'page' => $page,
    'normalizedSections' => $normalizedSections,
    'resolvedTheme' => $resolvedTheme,
    'website' => $website ?? null,
])
