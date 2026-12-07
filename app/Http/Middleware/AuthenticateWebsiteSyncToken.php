<?php

namespace App\Http\Middleware;

use App\Models\Website;
use App\Services\SyncTokenService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateWebsiteSyncToken
{
    public function __construct(
        protected SyncTokenService $syncTokens
    ) {}

    /**
     * Authenticate per-website Bearer sync tokens and enforce strict website scoping.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $bearerToken = $request->bearerToken();
        if (! $bearerToken) {
            return response()->json([
                'success' => false,
                'message' => 'Authentication token is required.',
            ], 401);
        }

        $routeWebsite = $request->route('website');
        $targetWebsite = $routeWebsite instanceof Website
            ? $routeWebsite
            : Website::on(TenantConnection::getCentralConnection())->find((int) $routeWebsite);

        if (! $targetWebsite) {
            return response()->json([
                'success' => false,
                'message' => 'Website not found.',
            ], 404);
        }

        if ($this->syncTokens->verifyForWebsite($targetWebsite, $bearerToken)) {
            return $next($request);
        }

        // Distinguish an authentic token belonging to another website (403) from an invalid/revoked token (401).
        $tokenOwner = $this->syncTokens->findWebsiteByToken($bearerToken);
        if ($tokenOwner instanceof Website && (int) $tokenOwner->id !== (int) $targetWebsite->id) {
            return response()->json([
                'success' => false,
                'message' => 'This sync credential is not authorized for the target website.',
            ], 403);
        }

        return response()->json([
            'success' => false,
            'message' => 'Invalid or revoked authentication token.',
        ], 401);
    }
}
