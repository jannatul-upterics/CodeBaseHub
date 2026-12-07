<?php

namespace App\Services;

use App\Http\Middleware\TenantConnection;
use App\Models\Page;
use App\Models\Template;
use App\Models\Website;
use Illuminate\Cache\TaggableStore;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

class PageResolutionService
{
    public function __construct(
        protected DomainResolutionService $domainResolution,
        protected TemplateBlueprintService $blueprintService,
        protected StyleResolverService $styleResolver
    ) {}

    /**
     * Resolve a published central page for admin preview strictly scoped by website_id or domain.
     * Rejects raw numeric IDs or ambiguous slugs across multiple websites when no website scope is provided.
     *
     * @return array{page: Page, sections: Collection<int, mixed>, metadata: mixed, website: ?Website}
     */
    public function resolveForAdminPreview(Request $request, string $identifier): array
    {
        $centralConn = TenantConnection::getCentralConnection();
        $website = null;

        if ($request->filled('website_id')) {
            $website = Website::on($centralConn)->find((int) $request->query('website_id'));
            if (! $website) {
                abort(404, 'Website not found');
            }

            Gate::authorize('view', $website);

            $page = $this->findPublishedWebsitePage($website, $identifier, $centralConn);
            if (! $page) {
                abort(404, 'Page not found');
            }

            return [
                'page' => $page,
                'sections' => $page->sections,
                'metadata' => $page->metadata->first(),
                'website' => $website,
            ];
        }

        $domainHeader = $request->header('X-Website-Domain')
            ?: $request->header('X-Tenant-Domain')
            ?: $request->query('domain');

        if ($domainHeader) {
            $website = $this->domainResolution->resolveActiveWebsite((string) $domainHeader);
            if (! $website) {
                abort(404, 'Website not found');
            }

            Gate::authorize('view', $website);

            $page = $this->findPublishedWebsitePage($website, $identifier, $centralConn);
            if (! $page) {
                abort(404, 'Page not found');
            }

            return [
                'page' => $page,
                'sections' => $page->sections,
                'metadata' => $page->metadata->first(),
                'website' => $website,
            ];
        }

        // Never allow raw numeric ID lookups across websites without explicit website_id
        if (ctype_digit($identifier)) {
            abort(404, 'Website scope required for ID preview');
        }

        $matches = Page::on($centralConn)
            ->where('slug', $identifier)
            ->where('status', 1)
            ->with(['sections', 'metadata', 'website', 'template'])
            ->get();

        // Ambiguous slug across multiple websites must specify website_id
        if ($matches->count() !== 1) {
            abort(404, 'Page not found');
        }

        /** @var Page $page */
        $page = $matches->first();
        if ($page->website) {
            Gate::authorize('view', $page->website);
        }

        return [
            'page' => $page,
            'sections' => $page->sections,
            'metadata' => $page->metadata->first(),
            'website' => $page->website,
        ];
    }

    /**
     * Resolve a published page explicitly scoped under its owning Website model.
     *
     * @return array{page: Page, sections: Collection<int, mixed>, metadata: mixed, website: Website}
     */
    public function resolveForWebsitePreview(Website $website, Page $page): array
    {
        if ((int) $page->website_id !== (int) $website->id) {
            abort(404, 'Page not found');
        }

        Gate::authorize('view', $website);

        if ((int) $page->status !== 1) {
            abort(404, 'Page not published');
        }

        $page->load(['sections', 'metadata', 'template']);

        return [
            'page' => $page,
            'sections' => $page->sections,
            'metadata' => $page->metadata->first(),
            'website' => $website,
        ];
    }

    /**
     * Resolve a published page and its sections/metadata from the active tenant database,
     * scoped strictly to the resolved website.
     *
     * @return array{page: object, sections: Collection<int, mixed>, metadata: ?object, website: Website}|null
     */
    /**
     * Resolve a published page and its sections/metadata strictly from the tenant database.
     *
     * @return array{page: object, sections: Collection<int, object>, metadata: ?object, websiteMetadata: ?object, website: Website}|null
     */
    public function resolvePublicTenantPage(Website $website, ?string $slug = null): ?array
    {
        if ((int) $website->status !== Website::STATUS_ACTIVE) {
            return null;
        }

        $normalizedSlug = trim((string) $slug, '/');
        $isHome = $normalizedSlug === '';

        $cacheKey = $this->publicPageCacheKey((int) $website->id, $isHome ? '__home__' : $normalizedSlug);
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && isset($cached['page'])) {
            $cached['website'] = $website;

            return $cached;
        }

        $query = DB::table('pages')->where('status', Page::STATUS_PUBLISHED);

        if (Schema::hasColumn('pages', 'deleted_at')) {
            $query->whereNull('deleted_at');
        }

        if (Schema::hasColumn('pages', 'website_id')) {
            $query->where(function ($builder) use ($website): void {
                $builder->where('website_id', $website->id)
                    ->orWhereNull('website_id');
            });
        }

        if ($isHome) {
            $page = (clone $query)
                ->where('is_homepage', 1)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->first();
        } else {
            $page = (clone $query)->where('slug', $normalizedSlug)->first();
        }

        if (! $page) {
            return null;
        }

        $sections = Schema::hasTable('page_sections')
            ? DB::table('page_sections')->where('page_id', $page->id)->orderBy('sort_order')->get()
            : collect();

        $metadata = Schema::hasTable('metadata')
            ? DB::table('metadata')->where('page_id', $page->id)->first()
            : null;

        $centralConn = TenantConnection::getCentralConnection();
        $websiteMetadata = Schema::connection($centralConn)->hasTable('metadata')
            ? DB::connection($centralConn)
                ->table('metadata')
                ->where('website_id', $website->id)
                ->whereNull('page_id')
                ->first()
            : null;

        $resolved = [
            'page' => $page,
            'sections' => $sections,
            'metadata' => $metadata,
            'websiteMetadata' => $websiteMetadata,
            'website' => $website,
        ];

        Cache::put($cacheKey, $resolved, now()->addMinutes(5));

        return $resolved;
    }

    /**
     * Resolve effective Template for rendering a page, falling back to website template cleanly.
     */
    public function resolveEffectiveTemplate(mixed $page, ?Website $website): ?Template
    {
        $centralConn = TenantConnection::getCentralConnection();

        if (! empty($page->template_id)) {
            $template = Template::on($centralConn)->find((int) $page->template_id);
            if ($template) {
                return $template;
            }
        }

        if (! empty($page->template_slug)) {
            $template = Template::on($centralConn)->where('slug', (string) $page->template_slug)->first();
            if ($template) {
                return $template;
            }
        }

        if ($website && $website->template_id) {
            return Template::on($centralConn)->find((int) $website->template_id);
        }

        return null;
    }

    /**
     * Retrieve cached active navigation pages strictly isolated per website ID.
     *
     * @return Collection<int, object>
     */
    public function getNavigationPages(?Website $website): Collection
    {
        if (! $website) {
            return collect();
        }

        $cacheKey = $this->navigationCacheKey((int) $website->id);

        return Cache::remember($cacheKey, now()->addMinutes(5), function () use ($website): Collection {
            $centralConn = TenantConnection::getCentralConnection();

            return DB::connection($centralConn)
                ->table('pages')
                ->where('website_id', $website->id)
                ->where('status', 1)
                ->whereNull('deleted_at')
                ->orderByDesc('is_homepage')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->limit(6)
                ->get(['title', 'slug', 'is_homepage']);
        });
    }

    public function navigationCacheKey(int $websiteId): string
    {
        return "navigation_pages_website_{$websiteId}";
    }

    public function publicPageVersionKey(int $websiteId): string
    {
        return "public_page_version_website_{$websiteId}";
    }

    public function publicPageCacheKey(int $websiteId, string $target): string
    {
        $version = (int) Cache::get($this->publicPageVersionKey($websiteId), 1);

        return "public_page_w{$websiteId}_v{$version}_".md5($target);
    }

    public function invalidateWebsitePageCache(?int $websiteId): void
    {
        if (! $websiteId) {
            return;
        }

        $versionKey = $this->publicPageVersionKey($websiteId);
        $currentVersion = (int) Cache::get($versionKey, 1);
        Cache::put($versionKey, $currentVersion + 1, now()->addDay());

        if (Cache::getStore() instanceof TaggableStore) {
            Cache::tags(['pages', "website_{$websiteId}"])->flush();
        } else {
            Cache::forget($this->navigationCacheKey($websiteId));
            Cache::forget("navigation_json_{$websiteId}");
            Cache::forget("sitemap_{$websiteId}");
        }
    }

    protected function findPublishedWebsitePage(Website $website, string $identifier, string $centralConn): ?Page
    {
        $query = Page::on($centralConn)
            ->where('website_id', $website->id)
            ->where('status', 1)
            ->with(['sections', 'metadata', 'template']);

        if (ctype_digit($identifier)) {
            $query->whereKey((int) $identifier);
        } else {
            $query->where('slug', $identifier);
        }

        return $query->first();
    }
}
