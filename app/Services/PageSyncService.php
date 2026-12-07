<?php

namespace App\Services;

use App\Exceptions\SyncConflictException;
use App\Http\Middleware\TenantConnection;
use App\Models\Metadata;
use App\Models\Page;
use App\Models\Website;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class PageSyncService
{
    /**
     * Prevents infinite synchronization loops.
     */
    public static bool $isSyncing = false;

    /**
     * Suppress synchronization during callback execution.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withoutSyncing(callable $callback): mixed
    {
        $previous = static::$isSyncing;
        static::$isSyncing = true;
        try {
            return $callback();
        } finally {
            static::$isSyncing = $previous;
        }
    }

    public static function isSyncing(): bool
    {
        return static::$isSyncing;
    }

    /**
     * Synchronize a central CodeBaseHub page record (stdClass or Page model) into the website's tenant database.
     * Supports creates, updates via central_page_id, legacy slug fallback, soft-deletes, sections, and metadata.
     */
    public function syncFromCodeBaseHub(object $centralRecord): bool
    {
        if (static::isSyncing()) {
            return true;
        }

        $centralConn = TenantConnection::getCentralConnection();
        $websiteId = $centralRecord->website_id ?? null;
        if (! $websiteId) {
            Log::warning('Website ID missing during syncFromCodeBaseHub', [
                'central_page_id' => $centralRecord->id ?? null,
            ]);

            return false;
        }

        $website = Website::on($centralConn)
            ->with('databaseConnection')
            ->find((int) $websiteId);

        if (! $website || ! $website->databaseConnection) {
            Log::warning('Website or tenant DB connection not found during syncFromCodeBaseHub', [
                'central_page_id' => $centralRecord->id ?? null,
                'website_id' => $websiteId,
            ]);

            return false;
        }

        $centralPage = $centralRecord instanceof Page
            ? $centralRecord
            : Page::on($centralConn)->withTrashed()->find((int) ($centralRecord->id ?? 0));

        if (! $centralPage) {
            Log::warning('Central page record not found during syncFromCodeBaseHub', [
                'central_page_id' => $centralRecord->id ?? null,
                'website_id' => $website->id,
            ]);

            return false;
        }

        if ($centralPage->trashed()) {
            return $this->deletePageFromTenant($centralPage, $website);
        }

        return $this->syncPageToTenant($centralPage, $website);
    }

    // The following methods are retained from the original service for future subtasks.
    public function configureTenantConnection(Website $website): bool
    {
        return TenantConnection::configure($website);
    }

    /**
     * Synchronize a CodeBaseHub Page (and its sections & metadata) to the tenant website database.
     */
    public function syncPageToTenant(Page $page, ?Website $website = null): bool
    {
        if (static::isSyncing()) {
            return true;
        }
        $website = $website ?? $page->website;
        if (! $website || ! $website->databaseConnection) {
            return false;
        }
        if (! $this->configureTenantConnection($website)) {
            return false;
        }
        try {
            return static::withoutSyncing(function () use ($page, $website): bool {
                $tenantDb = DB::connection('tenant');
                if (! Schema::connection('tenant')->hasTable('pages')) {
                    Log::warning('Tenant database missing pages table', ['page_id' => $page->id]);

                    return false;
                }
                $page->load(['sections', 'metadata', 'template']);
                $pageMeta = $page->metadata->first();
                $sectionsList = $page->sections->map(function ($s) {
                    return [
                        'id' => $s->id,
                        'section_name' => $s->section_name,
                        'section_type' => $s->section_type,
                        'content' => is_array($s->content) ? $s->content : json_decode((string) $s->content, true),
                        'sort_order' => (int) $s->sort_order,
                        'status' => (int) $s->status,
                    ];
                })->toArray();

                $robots = $pageMeta?->robots ?: ($page->is_indexable !== false ? 'index, follow' : 'noindex, nofollow');
                $syncHash = sha1(json_encode([
                    'title' => $page->title,
                    'slug' => $page->slug,
                    'page_type' => $page->page_type,
                    'is_homepage' => (bool) $page->is_homepage,
                    'status' => (int) $page->status,
                    'content' => $page->content,
                    'meta_title' => $pageMeta?->meta_title ?? $page->meta_title,
                    'meta_description' => $pageMeta?->meta_description ?? $page->meta_description,
                    'canonical_url' => $pageMeta?->canonical_url ?? $page->canonical_url,
                    'og_image' => $pageMeta?->og_image ?? $page->og_image,
                    'robots' => $robots,
                    'is_indexable' => $page->is_indexable !== false,
                    'template_id' => $page->template_id,
                    'sections' => $sectionsList,
                ]));

                $tenantPageId = $tenantDb->transaction(function () use ($tenantDb, $page, $website, $pageMeta, $sectionsList, $robots, $syncHash): int {
                    $tenantQuery = $tenantDb->table('pages');
                    $existing = null;

                    // 1. Match by central_page_id first
                    $hasCentralPageCol = Schema::connection('tenant')->hasColumn('pages', 'central_page_id');
                    if ($hasCentralPageCol) {
                        $existing = (clone $tenantQuery)->where('central_page_id', $page->id)->first();
                    }

                    // 2. Match by mapped tenant_page_id
                    if (! $existing && $page->tenant_page_id) {
                        $existing = (clone $tenantQuery)->where('id', $page->tenant_page_id)->first();
                    }

                    // 3. Legacy fallback matching by slug when central_page_id is unmapped
                    if (! $existing) {
                        $slugQuery = (clone $tenantQuery)->where('slug', $page->slug);
                        if ($hasCentralPageCol) {
                            $slugQuery->where(function ($q) use ($page): void {
                                $q->whereNull('central_page_id')->orWhere('central_page_id', $page->id);
                            });
                        }
                        $existing = $slugQuery->first();
                    }

                    $tenantData = [
                        'title' => $page->title,
                        'slug' => $page->slug,
                        'page_type' => $page->page_type ?: 'standard',
                        'is_homepage' => $page->is_homepage ? 1 : 0,
                        'status' => (int) $page->status,
                        'sort_order' => (int) ($page->sort_order ?? 0),
                        'is_indexable' => $page->is_indexable !== false ? 1 : 0,
                        'updated_at' => now(),
                    ];
                    if (Schema::connection('tenant')->hasColumn('pages', 'website_id')) {
                        $tenantData['website_id'] = $website->id;
                    }
                    if ($hasCentralPageCol) {
                        $tenantData['central_page_id'] = $page->id;
                    }
                    if (Schema::connection('tenant')->hasColumn('pages', 'template_id')) {
                        $tenantData['template_id'] = $page->template_id;
                    }
                    if (Schema::connection('tenant')->hasColumn('pages', 'template_slug')) {
                        $tenantData['template_slug'] = $page->template?->slug;
                    }
                    if (Schema::connection('tenant')->hasColumn('pages', 'content')) {
                        $tenantData['content'] = $page->content;
                    }
                    if (Schema::connection('tenant')->hasColumn('pages', 'meta_title')) {
                        $tenantData['meta_title'] = $pageMeta?->meta_title ?? $page->meta_title;
                    }
                    if (Schema::connection('tenant')->hasColumn('pages', 'meta_description')) {
                        $tenantData['meta_description'] = $pageMeta?->meta_description ?? $page->meta_description;
                    }
                    if (Schema::connection('tenant')->hasColumn('pages', 'canonical_url')) {
                        $tenantData['canonical_url'] = $pageMeta?->canonical_url ?? $page->canonical_url;
                    }
                    if (Schema::connection('tenant')->hasColumn('pages', 'og_image')) {
                        $tenantData['og_image'] = $pageMeta?->og_image ?? $page->og_image;
                    }
                    if (Schema::connection('tenant')->hasColumn('pages', 'sections_data')) {
                        $tenantData['sections_data'] = json_encode($sectionsList);
                    }
                    if (Schema::connection('tenant')->hasColumn('pages', 'sync_hash')) {
                        $tenantData['sync_hash'] = $syncHash;
                    }
                    if (Schema::connection('tenant')->hasColumn('pages', 'deleted_at')) {
                        $tenantData['deleted_at'] = null;
                    }

                    if ($existing) {
                        $tenantDb->table('pages')->where('id', $existing->id)->update($tenantData);
                        $resolvedTenantPageId = (int) $existing->id;
                    } else {
                        $tenantData['created_at'] = now();
                        $resolvedTenantPageId = (int) $tenantDb->table('pages')->insertGetId($tenantData);
                    }

                    // Sync sections to tenant if table exists
                    if (Schema::connection('tenant')->hasTable('page_sections')) {
                        $existingTenantSections = $tenantDb->table('page_sections')->where('page_id', $resolvedTenantPageId)->get();
                        $activeCentralSectionIds = [];
                        $hasCentralSectionCol = Schema::connection('tenant')->hasColumn('page_sections', 'central_section_id');
                        $matchedIds = [];
                        foreach ($page->sections as $sec) {
                            $contentJson = is_array($sec->content) ? json_encode($sec->content) : (string) $sec->content;
                            $secData = [
                                'page_id' => $resolvedTenantPageId,
                                'section_name' => $sec->section_name,
                                'section_type' => $sec->section_type,
                                'content' => $contentJson,
                                'sort_order' => (int) $sec->sort_order,
                                'status' => (int) $sec->status,
                                'updated_at' => now(),
                            ];
                            if ($hasCentralSectionCol) {
                                $secData['central_section_id'] = $sec->id;
                            }
                            $matching = null;
                            if ($hasCentralSectionCol) {
                                $matching = $existingTenantSections
                                    ->whereNotIn('id', $matchedIds)
                                    ->firstWhere('central_section_id', $sec->id);
                            }
                            if (! $matching) {
                                $matching = $existingTenantSections
                                    ->whereNotIn('id', $matchedIds)
                                    ->firstWhere('section_name', $sec->section_name);
                            }
                            if ($matching) {
                                $tenantDb->table('page_sections')->where('id', $matching->id)->update($secData);
                                $matchedIds[] = $matching->id;
                                $activeCentralSectionIds[] = $matching->id;
                            } else {
                                $secData['created_at'] = now();
                                $newId = $tenantDb->table('page_sections')->insertGetId($secData);
                                $matchedIds[] = $newId;
                                $activeCentralSectionIds[] = $newId;
                            }
                        }
                        $tenantDb->table('page_sections')
                            ->where('page_id', $resolvedTenantPageId)
                            ->whereNotIn('id', $activeCentralSectionIds)
                            ->delete();
                    }

                    // Sync metadata if table exists
                    if (Schema::connection('tenant')->hasTable('metadata')) {
                        $metaData = [
                            'page_id' => $resolvedTenantPageId,
                            'meta_title' => $pageMeta?->meta_title ?? $page->meta_title,
                            'meta_description' => $pageMeta?->meta_description ?? $page->meta_description,
                            'canonical_url' => $pageMeta?->canonical_url ?? $page->canonical_url,
                            'robots' => $robots,
                            'og_image' => $pageMeta?->og_image ?? $page->og_image,
                            'updated_at' => now(),
                        ];
                        if (Schema::connection('tenant')->hasColumn('metadata', 'website_id')) {
                            $metaData['website_id'] = $website->id;
                        }
                        if (Schema::connection('tenant')->hasColumn('metadata', 'central_metadata_id')) {
                            $metaData['central_metadata_id'] = $pageMeta?->id;
                        }

                        $existingMeta = $tenantDb->table('metadata')->where('page_id', $resolvedTenantPageId)->first();
                        if ($existingMeta) {
                            $tenantDb->table('metadata')->where('id', $existingMeta->id)->update($metaData);
                        } else {
                            $metaData['created_at'] = now();
                            $tenantDb->table('metadata')->insert($metaData);
                        }
                    }

                    return $resolvedTenantPageId;
                });

                // Update central mapping if needed
                if ($page->tenant_page_id !== $tenantPageId || $page->sync_hash !== $syncHash) {
                    $page->timestamps = false;
                    $page->update([
                        'tenant_page_id' => $tenantPageId,
                        'sync_hash' => $syncHash,
                    ]);
                    $page->timestamps = true;
                }

                return true;
            });
        } catch (Throwable $e) {
            Log::error('Failed to sync page to tenant: '.$e->getMessage(), [
                'page_id' => $page->id,
                'website_id' => $website->id ?? null,
                'trace' => $e->getTraceAsString(),
            ]);

            return false;
        }
    }

    /**
     * Delete (soft-delete if supported) a page from tenant database.
     */
    public function deletePageFromTenant(Page $page, ?Website $website = null): bool
    {
        if (static::isSyncing()) {
            return true;
        }
        $website = $website ?? $page->website;
        if (! $website || ! $website->databaseConnection) {
            return false;
        }
        if (! $this->configureTenantConnection($website)) {
            return false;
        }
        try {
            return static::withoutSyncing(function () use ($page): bool {
                $tenantDb = DB::connection('tenant');
                if (! Schema::connection('tenant')->hasTable('pages')) {
                    return true;
                }
                // Find tenant page
                $tenantPage = null;
                if ($page->tenant_page_id) {
                    $tenantPage = $tenantDb->table('pages')->where('id', $page->tenant_page_id)->first();
                }
                if (! $tenantPage && Schema::connection('tenant')->hasColumn('pages', 'central_page_id')) {
                    $tenantPage = $tenantDb->table('pages')->where('central_page_id', $page->id)->first();
                }
                if (! $tenantPage) {
                    $tenantPage = $tenantDb->table('pages')->where('slug', $page->slug)->first();
                }
                if ($tenantPage) {
                    if (Schema::connection('tenant')->hasColumn('pages', 'deleted_at')) {
                        // Soft delete on tenant to preserve related records and allow restoration
                        $tenantDb->table('pages')->where('id', $tenantPage->id)->update([
                            'deleted_at' => now(),
                        ]);
                    } else {
                        if (Schema::connection('tenant')->hasTable('page_sections')) {
                            $tenantDb->table('page_sections')->where('page_id', $tenantPage->id)->delete();
                        }
                        if (Schema::connection('tenant')->hasTable('metadata')) {
                            $tenantDb->table('metadata')->where('page_id', $tenantPage->id)->delete();
                        }
                        $tenantDb->table('pages')->where('id', $tenantPage->id)->delete();
                    }
                }

                return true;
            });
        } catch (Throwable $e) {
            Log::error('Failed to delete page from tenant: '.$e->getMessage(), [
                'page_id' => $page->id,
                'website_id' => $website->id ?? null,
            ]);

            return false;
        }
    }

    /**
     * Restore a soft-deleted page on tenant database.
     */
    public function restorePageOnTenant(Page $page, ?Website $website = null): bool
    {
        if (static::isSyncing()) {
            return true;
        }
        $website = $website ?? $page->website;
        if (! $website || ! $website->databaseConnection) {
            return false;
        }
        if (! $this->configureTenantConnection($website)) {
            return false;
        }
        try {
            return static::withoutSyncing(function () use ($page, $website): bool {
                $tenantDb = DB::connection('tenant');
                if (Schema::connection('tenant')->hasTable('pages')) {
                    if (Schema::connection('tenant')->hasColumn('pages', 'deleted_at')) {
                        $tenantQuery = $tenantDb->table('pages');
                        if ($page->tenant_page_id) {
                            $tenantQuery->where('id', $page->tenant_page_id)->update(['deleted_at' => null]);
                        } elseif (Schema::connection('tenant')->hasColumn('pages', 'central_page_id')) {
                            $tenantQuery->where('central_page_id', $page->id)->update(['deleted_at' => null]);
                        } else {
                            $tenantQuery->where('slug', $page->slug)->update(['deleted_at' => null]);
                        }
                    }
                }

                return $this->syncPageToTenant($page, $website);
            });
        } catch (Throwable $e) {
            Log::error('Failed to restore page on tenant: '.$e->getMessage(), [
                'page_id' => $page->id,
                'website_id' => $website->id ?? null,
            ]);

            return false;
        }
    }

    /**
     * Permanently remove a page from tenant database.
     */
    public function forceDeletePageFromTenant(Page $page, ?Website $website = null): bool
    {
        if (static::isSyncing()) {
            return true;
        }
        $website = $website ?? $page->website;
        if (! $website || ! $website->databaseConnection) {
            return false;
        }
        if (! $this->configureTenantConnection($website)) {
            return false;
        }
        try {
            return static::withoutSyncing(function () use ($page): bool {
                $tenantDb = DB::connection('tenant');
                if (! Schema::connection('tenant')->hasTable('pages')) {
                    return true;
                }
                $tenantPage = null;
                if ($page->tenant_page_id) {
                    $tenantPage = $tenantDb->table('pages')->where('id', $page->tenant_page_id)->first();
                }
                if (! $tenantPage && Schema::connection('tenant')->hasColumn('pages', 'central_page_id')) {
                    $tenantPage = $tenantDb->table('pages')->where('central_page_id', $page->id)->first();
                }
                if (! $tenantPage) {
                    $tenantPage = $tenantDb->table('pages')->where('slug', $page->slug)->first();
                }
                if ($tenantPage) {
                    if (Schema::connection('tenant')->hasTable('page_sections')) {
                        $tenantDb->table('page_sections')->where('page_id', $tenantPage->id)->delete();
                    }
                    if (Schema::connection('tenant')->hasTable('metadata')) {
                        $tenantDb->table('metadata')->where('page_id', $tenantPage->id)->delete();
                    }
                    $tenantDb->table('pages')->where('id', $tenantPage->id)->delete();
                }

                return true;
            });
        } catch (Throwable $e) {
            Log::error('Failed to force delete page from tenant: '.$e->getMessage(), [
                'page_id' => $page->id,
                'website_id' => $website->id ?? null,
            ]);

            return false;
        }
    }

    /**
     * Synchronize a page change from tenant back into CodeBaseHub, enforcing ownership and conflict rules.
     *
     * @throws SyncConflictException
     */
    public function syncFromTenant(Website $website, array|object $tenantData, string $action = 'save', bool $force = false): ?Page
    {
        $data = (array) $tenantData;
        $slug = (string) ($data['slug'] ?? '');
        $tenantId = $data['id'] ?? null;
        $centralPageId = $data['central_page_id'] ?? null;
        if ($slug === '' && ! $tenantId && ! $centralPageId) {
            return null;
        }

        return static::withoutSyncing(function () use ($website, $data, $slug, $tenantId, $centralPageId, $action, $force): ?Page {
            $centralConn = TenantConnection::getCentralConnection();
            $query = Page::on($centralConn)->where('website_id', $website->id);
            $page = null;
            if ($centralPageId) {
                $page = (clone $query)->where('id', $centralPageId)->first();
            }
            if (! $page && $tenantId) {
                $page = (clone $query)->where('tenant_page_id', $tenantId)->first();
            }
            if (! $page && $slug !== '') {
                $page = (clone $query)->where('slug', $slug)->first();
            }

            // Conflict protection: reject stale tenant timestamps trying to overwrite newer central updates
            if ($page && ! $force && ! empty($data['updated_at']) && $page->updated_at) {
                try {
                    $incomingUpdatedAt = Carbon::parse((string) $data['updated_at']);
                    if ($incomingUpdatedAt->lt($page->updated_at)) {
                        Log::warning('Sync conflict detected during syncFromTenant: incoming tenant record is older than central page', [
                            'website_id' => $website->id,
                            'page_id' => $page->id,
                            'incoming_updated_at' => $incomingUpdatedAt->toIso8601String(),
                            'central_updated_at' => $page->updated_at->toIso8601String(),
                        ]);

                        throw new SyncConflictException(
                            'Sync conflict: central page has newer updates than the incoming tenant payload.',
                            [
                                'page_id' => $page->id,
                                'central_updated_at' => $page->updated_at->toIso8601String(),
                                'incoming_updated_at' => $incomingUpdatedAt->toIso8601String(),
                            ]
                        );
                    }
                } catch (SyncConflictException $conflict) {
                    throw $conflict;
                } catch (Throwable) {
                    // Ignore unparseable timestamp strings and continue cleanly
                }
            }

            if ($action === 'delete') {
                if ($page) {
                    $page->delete();
                    app(PageResolutionService::class)->invalidateWebsitePageCache((int) $website->id);
                    app(PublicSitePayloadService::class)->invalidateWebsiteCache((int) $website->id);
                }

                return null;
            }

            // Save (create or update) while strictly locking central-owned website_id & existing template_id/master_page_id
            $isHomepage = ! empty($data['is_homepage']);
            if ($isHomepage) {
                Page::on($centralConn)->where('website_id', $website->id)
                    ->when($page, fn ($q) => $q->where('id', '!=', $page->id))
                    ->where('is_homepage', true)
                    ->update(['is_homepage' => false]);
            }
            $resolvedTemplateId = $page?->template_id ?? ($data['template_id'] ?? $website->template_id);
            $metaPayload = isset($data['metadata']) && is_array($data['metadata']) ? $data['metadata'] : [];

            $metaTitle = $metaPayload['meta_title'] ?? ($data['meta_title'] ?? $page?->meta_title);
            $metaDesc = $metaPayload['meta_description'] ?? ($data['meta_description'] ?? $page?->meta_description);
            $canonicalUrl = $metaPayload['canonical_url'] ?? ($data['canonical_url'] ?? $page?->canonical_url);
            $ogImage = $metaPayload['og_image'] ?? ($data['og_image'] ?? $page?->og_image);
            $robots = $metaPayload['robots'] ?? ($data['robots'] ?? 'index, follow');

            $pageFields = [
                'website_id' => $website->id,
                'template_id' => $resolvedTemplateId,
                'tenant_page_id' => $tenantId ?? $page?->tenant_page_id,
                'title' => $data['title'] ?? ($page?->title ?? ucfirst(str_replace(['-', '_'], ' ', $slug))),
                'slug' => $slug !== '' ? $slug : ($page?->slug ?? ''),
                'page_type' => $data['page_type'] ?? ($page?->page_type ?? 'standard'),
                'is_homepage' => $isHomepage,
                'status' => array_key_exists('status', $data) ? (int) $data['status'] : ($page?->status ?? 1),
                'content' => array_key_exists('content', $data) ? $data['content'] : $page?->content,
                'meta_title' => $metaTitle,
                'meta_description' => $metaDesc,
                'canonical_url' => $canonicalUrl,
                'og_image' => $ogImage,
                'sort_order' => array_key_exists('sort_order', $data) ? (int) $data['sort_order'] : ($page?->sort_order ?? 0),
                'is_indexable' => array_key_exists('is_indexable', $data) ? (bool) $data['is_indexable'] : ($page?->is_indexable ?? true),
                'sync_hash' => $data['sync_hash'] ?? $page?->sync_hash,
            ];
            if ($page) {
                $page->update($pageFields);
            } else {
                $page = Page::on($centralConn)->create($pageFields);
            }

            if ($metaTitle !== null || $metaDesc !== null || $canonicalUrl !== null || $ogImage !== null || ! empty($metaPayload)) {
                Metadata::on($centralConn)->updateOrCreate(
                    ['website_id' => $website->id, 'page_id' => $page->id],
                    [
                        'meta_title' => $metaTitle,
                        'meta_description' => $metaDesc,
                        'canonical_url' => $canonicalUrl,
                        'robots' => (string) $robots,
                        'og_image' => $ogImage,
                    ]
                );
            }

            // Sync sections if provided
            $sectionsData = $data['sections_data'] ?? null;
            if (is_string($sectionsData)) {
                $sectionsData = json_decode($sectionsData, true);
            }
            if (is_array($sectionsData)) {
                foreach ($sectionsData as $index => $sec) {
                    $secName = $sec['section_name'] ?? 'section_'.($index + 1);
                    $secType = $sec['section_type'] ?? 'content';
                    $secContent = $sec['content'] ?? [];
                    $secOrder = (int) ($sec['sort_order'] ?? ($index + 1));
                    $secStatus = (int) ($sec['status'] ?? 1);

                    $page->sections()->updateOrCreate(
                        ['section_name' => $secName],
                        [
                            'section_type' => $secType,
                            'content' => $secContent,
                            'sort_order' => $secOrder,
                            'status' => $secStatus,
                        ]
                    );
                }
            }

            app(PageResolutionService::class)->invalidateWebsitePageCache((int) $website->id);
            app(PublicSitePayloadService::class)->invalidateWebsiteCache((int) $website->id);

            return $page;
        });
    }

    /**
     * Synchronize all pages for a website to its tenant database.
     *
     * @return array{synced: int, errors: array<string>}
     */
    public function syncAllPagesForWebsite(Website $website): array
    {
        $result = ['synced' => 0, 'errors' => []];

        if (! $website->databaseConnection || $website->provisioning_status !== 'provisioned') {
            $result['errors'][] = "Website {$website->id} database is not provisioned.";

            return $result;
        }

        if (! $this->configureTenantConnection($website)) {
            $result['errors'][] = "Could not configure tenant connection for website {$website->id}";

            return $result;
        }

        try {
            $website->loadMissing(['pages.sections', 'pages.metadata']);
            foreach ($website->pages as $page) {
                if ($this->syncPageToTenant($page, $website)) {
                    $result['synced']++;
                } else {
                    $result['errors'][] = "Failed to sync page {$page->id}";
                }
            }
        } catch (Throwable $e) {
            $result['errors'][] = $e->getMessage();
        }

        return $result;
    }
}
