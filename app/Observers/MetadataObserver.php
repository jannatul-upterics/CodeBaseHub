<?php

namespace App\Observers;

use App\Models\Metadata;
use App\Services\PageResolutionService;
use App\Services\PageSyncService;
use App\Services\PublicSitePayloadService;

class MetadataObserver
{
    public function saved(Metadata $meta): void
    {
        if (PageSyncService::isSyncing()) {
            return;
        }

        $websiteId = $meta->website_id ?? $meta->page?->website_id;
        app(PageResolutionService::class)->invalidateWebsitePageCache($websiteId ? (int) $websiteId : null);
        app(PublicSitePayloadService::class)->invalidateWebsiteCache($websiteId ? (int) $websiteId : null);

        if ($meta->page) {
            app(PageSyncService::class)->syncPageToTenant($meta->page);
        }
    }

    public function deleted(Metadata $meta): void
    {
        if (PageSyncService::isSyncing()) {
            return;
        }

        $websiteId = $meta->website_id ?? $meta->page?->website_id;
        app(PageResolutionService::class)->invalidateWebsitePageCache($websiteId ? (int) $websiteId : null);
        app(PublicSitePayloadService::class)->invalidateWebsiteCache($websiteId ? (int) $websiteId : null);

        if ($meta->page) {
            app(PageSyncService::class)->syncPageToTenant($meta->page);
        }
    }
}
