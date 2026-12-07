@include('themes.partials.navbar', [
    'brandName' => $brandName ?? ($website?->website_name ?? 'Modern'),
    'resolvedTheme' => $resolvedTheme,
    'website' => $website ?? null,
    'links' => [
        ['label' => 'Platform', 'url' => '#overview'],
        ['label' => 'Features', 'url' => '#sections'],
        ['label' => 'Get Started', 'url' => '#contact'],
    ],
    'navInstanceId' => 'modern-nav',
])
