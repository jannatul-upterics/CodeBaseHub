<?php

namespace App\Routing;

use App\Services\DomainResolutionService;
use Illuminate\Http\Request;
use Illuminate\Routing\Matching\ValidatorInterface;
use Illuminate\Routing\Route;

class CentralHostValidator implements ValidatorInterface
{
    /**
     * Validate that routes restricted to central domains only match on central hosts.
     */
    public function matches(Route $route, Request $request): bool
    {
        $middlewares = $route->gatherMiddleware();

        if (! in_array('central', $middlewares, true)) {
            return true;
        }

        return app(DomainResolutionService::class)->isCentralHost($request->getHost());
    }
}
