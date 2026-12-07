@include('themes.partials.navbar', [
    'brandName' => $brandName ?? ($website?->website_name ?? 'Elegant'),
    'resolvedTheme' => $resolvedTheme,
    'website' => $website ?? null,
    'links' => [
        ['label' => 'Atelier', 'url' => '#overview'],
        ['label' => 'Curated', 'url' => '#sections'],
        ['label' => 'Inquire', 'url' => '#contact'],
    ],
    'navInstanceId' => 'elegant-nav',
])
