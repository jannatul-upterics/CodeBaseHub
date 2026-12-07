@php
    $styleResolver = app(\App\Services\StyleResolverService::class);
    $sectionRegistry = app(\App\Services\SectionRegistry::class);
    $blueprintService = app(\App\Services\TemplateBlueprintService::class);
    $pageResolution = app(\App\Services\PageResolutionService::class);

    $resolvedTheme = $resolvedTheme ?? $styleResolver->resolveForWebsite($website ?? null);
    $normalizedSections = $sectionRegistry->normalizeSections($sections ?? []);

    $effectiveTemplate = $pageResolution->resolveEffectiveTemplate($page, $website ?? null);

    $layoutView = $effectiveTemplate
        ? $blueprintService->resolveViewPath($effectiveTemplate, $resolvedTheme)
        : $resolvedTheme['layout_view'];

    $navPages = $pageResolution->getNavigationPages($website ?? null);

    $readMetaField = static function (mixed $source, string $key): ?string {
        if (! $source) {
            return null;
        }

        $value = is_array($source) ? ($source[$key] ?? null) : ($source->{$key} ?? null);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    };

    $websiteMeta = $websiteMetadata ?? null;
    $metaTitle = $readMetaField($metadata ?? null, 'meta_title');
    $metaDesc = $readMetaField($metadata ?? null, 'meta_description');
    $metaCanonical = $readMetaField($metadata ?? null, 'canonical_url');
    $metaRobots = $readMetaField($metadata ?? null, 'robots');
    $metaOgImage = $readMetaField($metadata ?? null, 'og_image');

    $websiteMetaTitle = $readMetaField($websiteMeta, 'meta_title');
    $websiteMetaDesc = $readMetaField($websiteMeta, 'meta_description');
    $websiteMetaCanonical = $readMetaField($websiteMeta, 'canonical_url');
    $websiteMetaRobots = $readMetaField($websiteMeta, 'robots');
    $websiteMetaOgImage = $readMetaField($websiteMeta, 'og_image');

    $pageTitle = $metaTitle ?: ($readMetaField($page, 'meta_title') ?: ($readMetaField($page, 'title') ?: ($websiteMetaTitle ?: ($website?->website_name ?? 'Page'))));
    $metaDescription = $metaDesc ?: ($readMetaField($page, 'meta_description') ?: ($websiteMetaDesc ?? ''));
    $canonicalUrl = $metaCanonical ?: ($readMetaField($page, 'canonical_url') ?: ($websiteMetaCanonical ?: url()->current()));
    $robotsDirective = $metaRobots ?: ((isset($page->is_indexable) && ! $page->is_indexable) ? 'noindex, nofollow' : $websiteMetaRobots);
    $rawOgImage = $metaOgImage ?: ($readMetaField($page, 'og_image') ?: ($websiteMetaOgImage ?: ($resolvedTheme['branding']['logo_url'] ?? null)));
    $ogImage = $styleResolver->resolvePublicAssetUrl($rawOgImage);
@endphp

@extends($layoutView, [
    'resolvedTheme' => $resolvedTheme,
    'template' => $effectiveTemplate,
    'normalizedSections' => $normalizedSections,
    'navPages' => $navPages,
    'pageTitle' => $pageTitle,
    'metaDescription' => $metaDescription,
    'canonicalUrl' => $canonicalUrl,
    'metaRobots' => $robotsDirective,
    'ogTitle' => $pageTitle,
    'ogDescription' => $metaDescription,
    'ogImage' => $ogImage,
    'ogUrl' => url()->current(),
    'brandName' => $website?->website_name ?? $pageTitle,
    'website' => $website ?? null,
    'isDomainRoute' => $isDomainRoute ?? (request()->routeIs('tenant.home', 'tenant.page') || request()->attributes->get('tenant_route_mode') === 'domain'),
])

@section('content')
    @include('templates.shared.section-renderer', [
        'page' => $page,
        'normalizedSections' => $normalizedSections,
        'resolvedTheme' => $resolvedTheme,
        'website' => $website ?? null,
    ])
@endsection
