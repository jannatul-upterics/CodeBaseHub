<?php

namespace App\Http\Middleware;

use App\Exceptions\TenantDatabaseConnectionException;
use App\Models\Domain;
use App\Models\Website;
use App\Models\WebsiteDatabaseConnection;
use App\Services\DomainResolutionService;
use App\Tenancy\Bootstrappers\WebsiteDatabaseTenancyBootstrapper;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class TenantConnection
{
    /**
     * Stored central database connection name.
     */
    public static ?string $centralConnection = null;

    /**
     * Retrieve the central database connection name.
     */
    public static function getCentralConnection(): string
    {
        if (app()->environment('testing')) {
            $current = (string) Config::get('database.default', 'sqlite');

            return $current !== 'tenant' ? $current : 'sqlite';
        }

        if (self::$centralConnection !== null && self::$centralConnection !== 'tenant') {
            return self::$centralConnection;
        }

        return app(WebsiteDatabaseTenancyBootstrapper::class)->resolveCentralConnection();
    }

    /**
     * Build the connection configuration array via WebsiteDatabaseTenancyBootstrapper.
     *
     * @return array<string, mixed>
     */
    public static function buildConnectionConfig(
        string $driver,
        string $host,
        int $port,
        string $database,
        string $username,
        ?string $password
    ): array {
        return app(WebsiteDatabaseTenancyBootstrapper::class)->buildConnectionConfig([
            'driver' => $driver,
            'host' => $host,
            'port' => $port,
            'database' => $database,
            'username' => $username,
            'password' => $password ?? '',
        ]);
    }

    /**
     * Configure runtime tenant database connection.
     *
     * @param  Website|WebsiteDatabaseConnection|array<string, mixed>  $connection
     */
    public static function configure(
        Website|WebsiteDatabaseConnection|array $connection,
        bool $switchDefault = false
    ): bool {
        return app(WebsiteDatabaseTenancyBootstrapper::class)->configureConnection($connection, $switchDefault);
    }

    /**
     * Configure raw connection parameters.
     */
    public static function configureRaw(
        string $driver,
        string $host,
        int $port,
        string $database,
        string $username,
        ?string $password,
        bool $switchDefault = false
    ): void {
        self::configure([
            'driver' => $driver,
            'host' => $host,
            'port' => $port,
            'database' => $database,
            'username' => $username,
            'password' => $password,
        ], $switchDefault);
    }

    /**
     * Handle an incoming request.
     */
    /**
     * Resolve the domain/website, bootstrap the tenant DB, and ensure revert on exit.
     */
    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        $strictMode = $mode === 'strict';
        $rawHost = $strictMode
            ? (string) ($request->header('Host') ?: $request->getHost())
            : (string) ($request->header('X-Tenant-Domain')
                ?: $request->header('X-Domain')
                ?: $request->header('Host')
                ?: $request->getHost());

        $resolution = app(DomainResolutionService::class);
        $host = $resolution->normalizeHost($rawHost);

        if ($strictMode && $resolution->isCentralHost($host)) {
            return $this->errorResponse($request, $strictMode, 'Domain not found', 404, 'Website Not Found', 'The requested website could not be found.');
        }

        $website = $resolution->resolveActiveWebsite($host);

        if (! $strictMode && ! $website && $request->route('website')) {
            $hasExplicitDomainHeader = $request->hasHeader('X-Tenant-Domain') || $request->hasHeader('X-Domain');
            $domainExistsInDb = $host !== '' && Domain::where('domain', $host)->exists();

            if (! $hasExplicitDomainHeader && ! $domainExistsInDb) {
                $websiteParam = $request->route('website');
                $candidate = $websiteParam instanceof Website ? $websiteParam : Website::find($websiteParam);
                if ($candidate && (int) $candidate->status === 1) {
                    $website = $candidate;
                }
            }
        }

        if (! $website) {
            return $this->errorResponse($request, $strictMode, 'Domain not found', 404, 'Website Not Found', 'The requested website could not be found or is inactive.');
        }

        if (! $website->databaseConnection()->exists()) {
            return $this->errorResponse(
                $request,
                $strictMode,
                'Tenant DB not configured',
                $strictMode && ! $request->expectsJson() ? 503 : 500,
                'Website Temporarily Unavailable',
                'This website is currently unavailable. Please try again later.'
            );
        }

        $bootstrapper = app(WebsiteDatabaseTenancyBootstrapper::class);

        try {
            $bootstrapper->bootstrap($website);
        } catch (TenantDatabaseConnectionException|Throwable $e) {
            Log::error('TenantConnection middleware failed to connect', [
                'website_id' => $website->id,
                'error' => $e->getMessage(),
            ]);

            return $this->errorResponse(
                $request,
                $strictMode,
                'Tenant database connection failed',
                503,
                'Website Temporarily Unavailable',
                'This website is temporarily unable to respond. Please try again shortly.'
            );
        }

        $request->attributes->set('website', $website);
        $request->attributes->set('tenant_route_mode', $strictMode ? 'domain' : 'site_page');

        try {
            return $next($request);
        } finally {
            $bootstrapper->revert();
        }
    }

    /**
     * Render a safe error response matching either JSON API callers or public HTML visitors.
     */
    protected function errorResponse(
        Request $request,
        bool $strictMode,
        string $jsonError,
        int $status,
        string $htmlTitle,
        string $htmlMessage,
    ): Response {
        if ($request->expectsJson() || ! $strictMode) {
            return response()->json(['error' => $jsonError], $status);
        }

        return response()->view('errors.public-site', [
            'status' => $status,
            'title' => $htmlTitle,
            'message' => $htmlMessage,
        ], $status);
    }
}
