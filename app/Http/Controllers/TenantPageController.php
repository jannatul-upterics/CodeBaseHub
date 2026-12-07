<?php

namespace App\Http\Controllers;

use App\Models\Website;
use App\Services\PageResolutionService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TenantPageController extends Controller
{
    public function __construct(
        protected PageResolutionService $pageResolution
    ) {}

    /**
     * Render or return a published page from the active tenant database strictly scoped to its domain website.
     */
    public function show(Request $request, ?string $slug = null): Response
    {
        /** @var Website|null $website */
        $website = $request->attributes->get('website');
        if (! $website) {
            abort(404, 'Website not found');
        }

        $resolved = $this->pageResolution->resolvePublicTenantPage($website, $slug);
        if (! $resolved) {
            abort(404, 'Page not found');
        }

        if ($request->wantsJson() || ! view()->exists('tenant.page')) {
            return response()->json([
                'success' => true,
                'page' => $resolved['page'],
                'sections' => $resolved['sections'],
                'metadata' => $resolved['metadata'],
                'website' => [
                    'id' => $website->id,
                    'name' => $website->website_name,
                    'domain' => $website->domain,
                ],
            ]);
        }

        $resolved['isDomainRoute'] = $request->attributes->get('tenant_route_mode') === 'domain'
            || $request->routeIs('tenant.home', 'tenant.page');

        return response()->view('tenant.page', $resolved);
    }
}
