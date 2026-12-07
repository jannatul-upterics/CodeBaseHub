<?php

namespace App\Http\Middleware;

use App\Services\DomainResolutionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCentralDomain
{
    public function __construct(protected DomainResolutionService $domainResolution) {}

    /**
     * Ensure the incoming request targets a configured central application host.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->domainResolution->isCentralHost($request->getHost())) {
            abort(404);
        }

        return $next($request);
    }
}
