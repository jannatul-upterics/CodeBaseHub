@php
    $componentPrefix = $resolvedTheme['component_prefix'] ?? 'themes.modern.components';
    $hasHeroSection = collect($normalizedSections)->contains(fn (array $s): bool => $s['type'] === 'hero');
@endphp

@if (! $hasHeroSection)
    @include($componentPrefix.'.hero', [
        'section' => [
            'type' => 'hero',
            'name' => $page->page_type ?? 'Page',
            'eyebrow' => ucfirst((string) ($page->page_type ?? 'Standard')).' Page',
            'heading' => $page->title ?? 'Untitled Page',
            'subheading' => null,
            'body' => ! empty($page->content) ? (string) $page->content : null,
            'button_text' => null,
            'button_url' => '#',
            'secondary_button_text' => null,
            'secondary_button_url' => '#',
        ],
    ])
@elseif (! empty($page->content))
    @include($componentPrefix.'.section', [
        'section' => [
            'type' => 'content',
            'name' => $page->title ?? 'Overview',
            'eyebrow' => null,
            'heading' => $page->title ?? 'Overview',
            'subheading' => null,
            'body' => (string) $page->content,
            'button_text' => null,
            'button_url' => '#',
            'items' => [],
        ],
    ])
@endif

@foreach ($normalizedSections as $section)
    @php
        $component = in_array($section['component'], ['hero', 'cards', 'section'], true)
            ? $section['component']
            : 'section';
    @endphp
    @include($componentPrefix.'.'.$component, ['section' => $section])
@endforeach
