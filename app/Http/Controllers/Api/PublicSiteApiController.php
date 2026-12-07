<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublicSettingsResource;
use App\Http\Resources\PublicSiteResource;
use App\Http\Resources\PublicThemeResource;
use App\Models\Website;
use App\Services\DomainResolutionService;
use App\Services\PublicSitePayloadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicSiteApiController extends Controller
{
    public function __construct(
        protected DomainResolutionService $domainResolution,
        protected PublicSitePayloadService $payloadService
    ) {}

    /**
     * Unified endpoint exposing public website configuration, theme, settings, SEO, and assets.
     *
     * GET /api/v1/site
     */
    public function site(Request $request): JsonResponse
    {
        $website = $this->resolveWebsite($request);

        if (! $website) {
            return $this->notFoundResponse();
        }

        $payload = $this->payloadService->buildSitePayload($website);

        return response()->json([
            'success' => true,
            'data' => (new PublicSiteResource($payload))->resolve($request),
        ]);
    }

    /**
     * Expose resolved public theme and visual customization configuration.
     *
     * GET /api/v1/theme
     */
    public function theme(Request $request): JsonResponse
    {
        $website = $this->resolveWebsite($request);

        if (! $website) {
            return $this->notFoundResponse();
        }

        $payload = $this->payloadService->getThemePayload($website);

        return response()->json([
            'success' => true,
            'data' => (new PublicThemeResource($payload))->resolve($request),
        ]);
    }

    /**
     * Expose public website settings, SEO metadata, and branding asset URLs.
     *
     * GET /api/v1/settings
     */
    public function settings(Request $request): JsonResponse
    {
        $website = $this->resolveWebsite($request);

        if (! $website) {
            return $this->notFoundResponse();
        }

        $payload = $this->payloadService->getSettingsPayload($website);

        return response()->json([
            'success' => true,
            'data' => (new PublicSettingsResource($payload))->resolve($request),
        ]);
    }

    /**
     * Resolve the active website strictly from a verified/active domain (never client website_id/tenant_id).
     */
    protected function resolveWebsite(Request $request): ?Website
    {
        $candidate = $request->header('X-Website-Domain')
            ?: $request->query('domain');

        if (! $candidate) {
            $host = $request->getHost();
            if ($host !== '' && ! $this->domainResolution->isCentralHost($host)) {
                $candidate = $host;
            }
        }

        if (! $candidate) {
            return null;
        }

        $website = $this->domainResolution->resolveActiveWebsite((string) $candidate);

        if (! $website || (int) $website->status !== Website::STATUS_ACTIVE) {
            return null;
        }

        return $website;
    }

    protected function notFoundResponse(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Website not found or inactive.',
        ], 404);
    }
}
