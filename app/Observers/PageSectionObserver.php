<?php

namespace App\Observers;

use App\Models\PageSection;
use App\Services\PageResolutionService;
use App\Services\PageSyncService;
use App\Services\PublicSitePayloadService;

class PageSectionObserver
{
    public function saved(PageSection $section): void
    {
        if (PageSyncService::isSyncing()) {
            return;
        }

        if ($section->page) {
            $section->page->load('sections');
            $websiteId = (int) $section->page->website_id;
            app(PageResolutionService::class)->invalidateWebsitePageCache($websiteId);
            app(PublicSitePayloadService::class)->invalidateWebsiteCache($websiteId);
            app(PageSyncService::class)->syncPageToTenant($section->page);
        }
    }

    public function deleted(PageSection $section): void
    {
        if (PageSyncService::isSyncing()) {
            return;
        }

        if ($section->page) {
            $section->page->load('sections');
            $websiteId = (int) $section->page->website_id;
            app(PageResolutionService::class)->invalidateWebsitePageCache($websiteId);
            app(PublicSitePayloadService::class)->invalidateWebsiteCache($websiteId);
            app(PageSyncService::class)->syncPageToTenant($section->page);
        }
    }
}
