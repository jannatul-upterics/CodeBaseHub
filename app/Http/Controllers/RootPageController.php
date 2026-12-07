<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureCentralDomain;
use App\Http\Middleware\TenantConnection;
use App\Services\DomainResolutionService;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Http\Request;
use Illuminate\Routing\Pipeline;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Symfony\Component\HttpFoundation\Response;

class RootPageController extends Controller
{
    public function __construct(
        protected DomainResolutionService $domainResolution
    ) {}

    /**
     * Dispatch root requests either to the central dashboard or the resolved tenant website homepage.
     */
    public function __invoke(Request $request): Response
    {
        if ($this->domainResolution->isCentralHost($request->getHost())) {
            return (new Pipeline(app()))
                ->send($request)
                ->through([
                    EnsureCentralDomain::class,
                    Authenticate::class,
                ])
                ->then(function (): Response {
                    $result = app(DashboardController::class)->index();

                    return $result instanceof Response ? $result : response($result);
                });
        }

        return (new Pipeline(app()))
            ->send($request)
            ->through([
                PreventAccessFromCentralDomains::class,
                TenantConnection::class.':strict',
            ])
            ->then(fn (Request $req): Response => app(TenantPageController::class)->show($req));
    }
}
