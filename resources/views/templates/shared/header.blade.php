@php
    $hasHeaderSection = collect($normalizedSections ?? [])->contains(
        fn ($s): bool => (is_array($s) ? ($s['canonical_type'] ?? $s['type'] ?? '') : '') === 'header'
    );
    $componentPrefix = $resolvedTheme['component_prefix'] ?? 'themes.modern.components';
    $brandLabel = $brandName ?? ($website?->website_name ?? 'Website');
    $navLinks = $navPages ?? collect();
    $useCleanDomainLinks = (bool) ($isDomainRoute ?? (request()->routeIs('tenant.home', 'tenant.page') || request()->attributes->get('tenant_route_mode') === 'domain'));
    $brandHref = $useCleanDomainLinks ? '/' : '#top';
@endphp

@if (! empty($topNotice))
    <div class="cbh-tpl-topstrip">
        <div class="cbh-container cbh-tpl-topstrip-inner">
            <span>{{ $topNotice }}</span>
            <span>{{ $website?->domain ?? '' }}</span>
        </div>
    </div>
@endif

@if (! $hasHeaderSection)
    @if ($navLinks->isEmpty())
        @include($componentPrefix.'.navbar', [
            'brandName' => $brandLabel,
            'brandHref' => $brandHref,
            'resolvedTheme' => $resolvedTheme,
            'website' => $website ?? null,
        ])
    @else
        @php
            $mappedLinks = $navLinks->map(function ($navPage) use ($useCleanDomainLinks): array {
                $slug = ltrim((string) ($navPage->slug ?? 'home'), '/');
                $isHomeNav = (bool) ($navPage->is_homepage ?? false);

                return [
                    'label' => $navPage->title ?? 'Page',
                    'url' => $useCleanDomainLinks
                        ? ($isHomeNav || $slug === '' ? '/' : '/'.$slug)
                        : '/site-page/'.($slug !== '' ? $slug : 'home'),
                ];
            })->all();
        @endphp
        @include('themes.partials.navbar', [
            'brandName' => $brandLabel,
            'brandHref' => $brandHref,
            'resolvedTheme' => $resolvedTheme,
            'website' => $website ?? null,
            'links' => $mappedLinks,
            'navAriaLabel' => 'Primary template navigation',
            'navInstanceId' => 'tpl-header',
        ])
    @endif
@endif
