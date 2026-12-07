<?php

namespace App\Providers;

use App\Models\Metadata;
use App\Models\Page;
use App\Models\PageSection;
use App\Observers\MetadataObserver;
use App\Observers\PageObserver;
use App\Observers\PageSectionObserver;
use App\Routing\CentralHostValidator;
use App\Services\DatabaseDriverManager;
use App\Services\DomainResolutionService;
use App\Services\DomainVerificationService;
use App\Services\PageSyncService;
use App\Services\PublicSitePayloadService;
use App\Services\SyncTokenService;
use App\Services\TenantSyncOrchestrator;
use App\Services\WebsiteProvisioningService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(DatabaseDriverManager::class);
        $this->app->singleton(WebsiteProvisioningService::class);
        $this->app->singleton(PageSyncService::class);
        $this->app->singleton(DomainResolutionService::class);
        $this->app->singleton(DomainVerificationService::class);
        $this->app->singleton(PublicSitePayloadService::class);
        $this->app->singleton(SyncTokenService::class);
        $this->app->singleton(TenantSyncOrchestrator::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        RateLimiter::for('website-sync', function (Request $request): Limit {
            $websiteParam = $request->route('website');
            $websiteId = is_object($websiteParam) ? $websiteParam->id : (int) $websiteParam;

            return Limit::perMinute(60)
                ->by($websiteId.':'.$request->ip())
                ->response(function () {
                    return response()->json([
                        'success' => false,
                        'message' => 'Too many synchronization requests. Please slow down and try again.',
                    ], 429);
                });
        });

        $validators = LaravelRoute::getValidators();
        $hasCentralValidator = collect($validators)->contains(
            fn (object $validator): bool => $validator instanceof CentralHostValidator
        );

        if (! $hasCentralValidator) {
            LaravelRoute::$validators = [...$validators, new CentralHostValidator];
        }

        Page::observe(PageObserver::class);
        PageSection::observe(PageSectionObserver::class);
        Metadata::observe(MetadataObserver::class);
    }
}
