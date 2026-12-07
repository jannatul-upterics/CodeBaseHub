@include('themes.partials.navbar', [
    'brandName' => $brandName ?? ($website?->website_name ?? 'Minimal'),
    'resolvedTheme' => $resolvedTheme,
    'website' => $website ?? null,
    'links' => [
        ['label' => 'Index', 'url' => '#overview'],
        ['label' => 'Notes', 'url' => '#sections'],
        ['label' => 'Colophon', 'url' => '#contact'],
    ],
    'navInstanceId' => 'minimal-nav',
])
