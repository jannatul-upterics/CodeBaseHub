@include('themes.partials.navbar', [
    'brandName' => $brandName ?? ($website?->website_name ?? 'Gothic'),
    'resolvedTheme' => $resolvedTheme,
    'website' => $website ?? null,
    'links' => [
        ['label' => 'Chronicle', 'url' => '#overview'],
        ['label' => 'Sanctuary', 'url' => '#sections'],
        ['label' => 'Invoke', 'url' => '#contact'],
    ],
    'navInstanceId' => 'gothic-nav',
])
