@php
    $sectionRegistry = app(\App\Services\SectionRegistry::class);
    $componentPrefix = $resolvedTheme['component_prefix'] ?? 'themes.modern.components';
    $hasHeroSection = collect($normalizedSections)->contains(fn (array $s): bool => ($s['canonical_type'] ?? $s['type']) === 'hero');
@endphp

@if (! $hasHeroSection)
    @include('components.sections.hero', [
        'resolvedTheme' => $resolvedTheme,
        'website' => $website ?? null,
        'section' => [
            'type' => 'hero',
            'canonical_type' => 'hero',
            'name' => $page->page_type ?? 'Page',
            'eyebrow' => ucfirst((string) ($page->page_type ?? 'Standard')).' Page',
            'heading' => $page->title ?? 'Untitled Page',
            'subheading' => null,
            'body' => ! empty($page->content) ? (string) $page->content : null,
            'button_text' => null,
            'button_url' => '#',
            'secondary_button_text' => null,
            'secondary_button_url' => '#',
            'alignment' => 'left',
            'background_image' => null,
        ],
    ])
@elseif (! empty($page->content))
    @include('components.sections.text', [
        'resolvedTheme' => $resolvedTheme,
        'website' => $website ?? null,
        'section' => [
            'type' => 'text',
            'canonical_type' => 'text',
            'name' => $page->title ?? 'Overview',
            'eyebrow' => null,
            'heading' => $page->title ?? 'Overview',
            'safe_body_html' => $sectionRegistry->sanitizeRichText((string) $page->content),
            'alignment' => 'left',
            'background_style' => 'surface',
        ],
    ])
@endif

@foreach ($normalizedSections as $section)
    @php
        $componentView = $section['component_view']
            ?? $sectionRegistry->resolveComponentView((string) ($section['type'] ?? 'fallback'));
    @endphp
    @include($componentView, [
        'section' => $section,
        'resolvedTheme' => $resolvedTheme,
        'website' => $website ?? null,
    ])
@endforeach
