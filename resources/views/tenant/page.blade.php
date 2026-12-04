@php
    $styleResolver = app(\App\Services\StyleResolverService::class);
    $sectionRegistry = app(\App\Services\SectionRegistry::class);

    $resolvedTheme = $resolvedTheme ?? $styleResolver->resolveForWebsite($website ?? null);
    $normalizedSections = $sectionRegistry->normalizeSections($sections ?? []);

    $metaTitle = null;
    $metaDesc = null;
    if (isset($metadata) && $metadata) {
        $metaTitle = is_array($metadata) ? ($metadata['meta_title'] ?? null) : ($metadata->meta_title ?? null);
        $metaDesc = is_array($metadata) ? ($metadata['meta_description'] ?? null) : ($metadata->meta_description ?? null);
    }

    $pageTitle = $metaTitle ?: ($page->meta_title ?? $page->title ?? ($website->website_name ?? 'Page'));
    $metaDescription = $metaDesc ?: ($page->meta_description ?? '');
@endphp

@extends($resolvedTheme['layout_view'], [
    'resolvedTheme' => $resolvedTheme,
    'pageTitle' => $pageTitle,
    'metaDescription' => $metaDescription,
    'brandName' => $website->website_name ?? $pageTitle,
    'website' => $website ?? null,
])

@section('content')
    @include('themes.partials.page-content', [
        'page' => $page,
        'normalizedSections' => $normalizedSections,
        'resolvedTheme' => $resolvedTheme,
        'website' => $website ?? null,
    ])
@endsection
