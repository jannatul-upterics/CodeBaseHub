<?php

namespace App\Services;

use App\Http\Middleware\TenantConnection;
use App\Models\Media;
use App\Models\Metadata;
use App\Models\Setting;
use App\Models\Website;
use App\Models\WebsiteThemeSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class TenantSyncOrchestrator
{
    public function __construct(
        protected PageSyncService $pageSync,
        protected StyleResolverService $styleResolver,
        protected PageResolutionService $pageResolution,
        protected DomainResolutionService $domainResolution,
        protected PublicSitePayloadService $publicPayload,
        protected DatabaseDriverManager $driverManager
    ) {}

    /**
     * Synchronize all public website configuration and content modules to the tenant database.
     *
     * @return array{
     *     success: bool,
     *     locked?: bool,
     *     status: string,
     *     message: string,
     *     modules: array<string, array{success: bool, synced: int, deleted?: int, error?: string}>
     * }
     */
    public function publishAll(Website $website): array
    {
        $lock = Cache::lock($this->lockKey((int) $website->id), 120);

        if (! $lock->get()) {
            return [
                'success' => false,
                'locked' => true,
                'status' => 'running',
                'message' => 'A synchronization run is already in progress for this website. Please wait for it to finish.',
                'modules' => [],
            ];
        }

        try {
            $website->loadMissing(['databaseConnection', 'domains', 'template']);
            $website->forceFill([
                'sync_status' => 'running',
                'last_sync_error' => null,
            ])->save();

            if (! $website->databaseConnection || $website->provisioning_status !== 'provisioned') {
                $error = 'Tenant database is not provisioned or configured.';
                $this->recordFailure($website, 'failed', $error, []);

                return [
                    'success' => false,
                    'status' => 'failed',
                    'message' => $error,
                    'modules' => [],
                ];
            }

            if (! $this->pageSync->configureTenantConnection($website)) {
                $error = 'Could not configure the tenant database connection.';
                $this->recordFailure($website, 'failed', $error, []);

                return [
                    'success' => false,
                    'status' => 'failed',
                    'message' => $error,
                    'modules' => [],
                ];
            }

            $modules = [
                'theme' => $this->syncThemeSettings($website),
                'settings' => $this->syncSettings($website),
                'media' => $this->syncMedia($website),
                'metadata' => $this->syncWebsiteMetadata($website),
                'pages' => $this->syncPages($website),
                'cache' => $this->invalidateAllCaches($website),
            ];

            $succeeded = collect($modules)->filter(fn (array $m): bool => $m['success'])->count();
            $failedModules = collect($modules)
                ->filter(fn (array $m): bool => ! $m['success'])
                ->map(fn (array $m, string $name): string => $name.': '.($m['error'] ?? 'Unknown error'))
                ->values()
                ->all();

            if (empty($failedModules)) {
                $website->forceFill([
                    'sync_status' => 'completed',
                    'last_synced_at' => now(),
                    'last_sync_error' => null,
                    'last_sync_summary' => $modules,
                ])->save();

                return [
                    'success' => true,
                    'status' => 'completed',
                    'message' => 'Website published and synchronized successfully across all modules.',
                    'modules' => $modules,
                ];
            }

            $status = $succeeded > 0 ? 'partial' : 'failed';
            $combinedError = $this->sanitizeError(implode(' | ', $failedModules), $website);
            $this->recordFailure($website, $status, $combinedError, $modules);

            return [
                'success' => false,
                'status' => $status,
                'message' => "Synchronization finished with {$status} errors: {$combinedError}",
                'modules' => $modules,
            ];
        } finally {
            $lock->release();
        }
    }

    /**
     * Synchronize central WebsiteThemeSetting rows and active theme metadata into tenant DB.
     *
     * @return array{success: bool, synced: int, deleted: int, error?: string}
     */
    public function syncThemeSettings(Website $website): array
    {
        if (! $this->pageSync->configureTenantConnection($website)) {
            return ['success' => false, 'synced' => 0, 'deleted' => 0, 'error' => 'Could not connect to tenant DB.'];
        }

        try {
            $tenantSchema = Schema::connection('tenant');
            if (! $tenantSchema->hasTable('website_theme_settings')) {
                return ['success' => false, 'synced' => 0, 'deleted' => 0, 'error' => 'Tenant database is missing website_theme_settings table.'];
            }

            $centralConn = TenantConnection::getCentralConnection();
            $centralSettings = WebsiteThemeSetting::on($centralConn)
                ->with('theme')
                ->where('website_id', $website->id)
                ->orderBy('id')
                ->get();

            $resolved = $this->styleResolver->resolveForWebsite($website);
            $tenantDb = DB::connection('tenant');

            $hasCentralId = $tenantSchema->hasColumn('website_theme_settings', 'central_theme_setting_id');
            $hasThemeSlug = $tenantSchema->hasColumn('website_theme_settings', 'theme_slug');
            $hasThemeName = $tenantSchema->hasColumn('website_theme_settings', 'theme_name');
            $hasThemeType = $tenantSchema->hasColumn('website_theme_settings', 'theme_type');

            return $tenantDb->transaction(function () use (
                $tenantDb,
                $website,
                $centralSettings,
                $resolved,
                $hasCentralId,
                $hasThemeSlug,
                $hasThemeName,
                $hasThemeType
            ): array {
                $synced = 0;
                $centralIds = [];

                foreach ($centralSettings as $setting) {
                    $centralIds[] = (int) $setting->id;
                    $theme = $setting->theme;

                    $payload = [
                        'website_id' => $website->id,
                        'theme_id' => $setting->theme_id,
                        'setting_key' => $setting->setting_key,
                        'setting_value' => $setting->setting_value,
                        'updated_at' => now(),
                    ];

                    if ($hasCentralId) {
                        $payload['central_theme_setting_id'] = $setting->id;
                    }
                    if ($hasThemeSlug) {
                        $payload['theme_slug'] = $theme?->slug ?? ($resolved['theme_slug'] ?? null);
                    }
                    if ($hasThemeName) {
                        $payload['theme_name'] = $theme?->theme_name ?? ($resolved['theme_name'] ?? null);
                    }
                    if ($hasThemeType) {
                        $payload['theme_type'] = $resolved['theme_type'] ?? null;
                    }

                    $existing = null;
                    if ($hasCentralId) {
                        $existing = $tenantDb->table('website_theme_settings')
                            ->where('central_theme_setting_id', $setting->id)
                            ->first();
                    }
                    if (! $existing) {
                        $existing = $tenantDb->table('website_theme_settings')
                            ->where('website_id', $website->id)
                            ->where('setting_key', $setting->setting_key)
                            ->when($setting->theme_id, fn ($q) => $q->where('theme_id', $setting->theme_id))
                            ->first();
                    }

                    if ($existing) {
                        $tenantDb->table('website_theme_settings')->where('id', $existing->id)->update($payload);
                    } else {
                        $payload['created_at'] = now();
                        $tenantDb->table('website_theme_settings')->insert($payload);
                    }

                    $synced++;
                }

                $deleted = 0;
                if ($hasCentralId) {
                    $deleteQuery = $tenantDb->table('website_theme_settings')
                        ->whereNotNull('central_theme_setting_id');

                    if (! empty($centralIds)) {
                        $deleteQuery->whereNotIn('central_theme_setting_id', $centralIds);
                    }

                    $deleted = $deleteQuery->delete();
                }

                return ['success' => true, 'synced' => $synced, 'deleted' => $deleted];
            });
        } catch (Throwable $e) {
            return [
                'success' => false,
                'synced' => 0,
                'deleted' => 0,
                'error' => $this->sanitizeError($e->getMessage(), $website),
            ];
        }
    }

    /**
     * Synchronize central Setting rows into the tenant DB while protecting tenant-only settings.
     *
     * @return array{success: bool, synced: int, skipped: int, deleted: int, error?: string}
     */
    public function syncSettings(Website $website): array
    {
        if (! $this->pageSync->configureTenantConnection($website)) {
            return ['success' => false, 'synced' => 0, 'skipped' => 0, 'deleted' => 0, 'error' => 'Could not connect to tenant DB.'];
        }

        try {
            $tenantSchema = Schema::connection('tenant');
            if (! $tenantSchema->hasTable('settings')) {
                return ['success' => false, 'synced' => 0, 'skipped' => 0, 'deleted' => 0, 'error' => 'Tenant database is missing settings table.'];
            }

            $centralConn = TenantConnection::getCentralConnection();
            $centralSettings = Setting::on($centralConn)
                ->where('website_id', $website->id)
                ->where('setting_key', '!=', 'provisioning_error')
                ->orderBy('id')
                ->get();

            $tenantDb = DB::connection('tenant');
            $hasCentralId = $tenantSchema->hasColumn('settings', 'central_setting_id');
            $hasType = $tenantSchema->hasColumn('settings', 'type');
            $hasGroup = $tenantSchema->hasColumn('settings', 'group');
            $hasPublic = $tenantSchema->hasColumn('settings', 'is_public');
            $hasSource = $tenantSchema->hasColumn('settings', 'source');

            return $tenantDb->transaction(function () use (
                $tenantDb,
                $website,
                $centralSettings,
                $hasCentralId,
                $hasType,
                $hasGroup,
                $hasPublic,
                $hasSource
            ): array {
                $synced = 0;
                $skipped = 0;
                $centralIds = [];

                foreach ($centralSettings as $setting) {
                    $centralIds[] = (int) $setting->id;

                    $existing = null;
                    if ($hasCentralId) {
                        $existing = $tenantDb->table('settings')
                            ->where('central_setting_id', $setting->id)
                            ->first();
                    }

                    if (! $existing) {
                        $byKey = $tenantDb->table('settings')
                            ->where('setting_key', $setting->setting_key)
                            ->first();

                        // Never overwrite settings owned strictly by the tenant application
                        if ($byKey && $hasSource && ($byKey->source ?? 'central') === 'tenant' && ($byKey->central_setting_id ?? null) === null) {
                            $skipped++;

                            continue;
                        }

                        $existing = $byKey;
                    }

                    $payload = [
                        'website_id' => $website->id,
                        'setting_key' => $setting->setting_key,
                        'setting_value' => $setting->setting_value,
                        'updated_at' => now(),
                    ];

                    if ($hasCentralId) {
                        $payload['central_setting_id'] = $setting->id;
                    }
                    if ($hasType) {
                        $payload['type'] = $setting->type ?: $this->inferSettingType($setting->setting_value);
                    }
                    if ($hasGroup) {
                        $payload['group'] = $setting->group ?: 'general';
                    }
                    if ($hasPublic) {
                        $payload['is_public'] = $setting->is_public ? 1 : 0;
                    }
                    if ($hasSource) {
                        $payload['source'] = 'central';
                    }

                    if ($existing) {
                        $tenantDb->table('settings')->where('id', $existing->id)->update($payload);
                    } else {
                        $payload['created_at'] = now();
                        $tenantDb->table('settings')->insert($payload);
                    }

                    $synced++;
                }

                $deleted = 0;
                if ($hasCentralId) {
                    $deleteQuery = $tenantDb->table('settings')
                        ->whereNotNull('central_setting_id');

                    if ($hasSource) {
                        $deleteQuery->where('source', 'central');
                    }

                    if (! empty($centralIds)) {
                        $deleteQuery->whereNotIn('central_setting_id', $centralIds);
                    }

                    $deleted = $deleteQuery->delete();
                }

                return ['success' => true, 'synced' => $synced, 'skipped' => $skipped, 'deleted' => $deleted];
            });
        } catch (Throwable $e) {
            return [
                'success' => false,
                'synced' => 0,
                'skipped' => 0,
                'deleted' => 0,
                'error' => $this->sanitizeError($e->getMessage(), $website),
            ];
        }
    }

    /**
     * Synchronize central Media metadata and resolved public URLs into tenant DB.
     *
     * @return array{success: bool, synced: int, deleted: int, error?: string}
     */
    public function syncMedia(Website $website): array
    {
        if (! $this->pageSync->configureTenantConnection($website)) {
            return ['success' => false, 'synced' => 0, 'deleted' => 0, 'error' => 'Could not connect to tenant DB.'];
        }

        try {
            $tenantSchema = Schema::connection('tenant');
            if (! $tenantSchema->hasTable('media')) {
                return ['success' => false, 'synced' => 0, 'deleted' => 0, 'error' => 'Tenant database is missing media table.'];
            }

            $centralConn = TenantConnection::getCentralConnection();
            $centralMedia = Media::on($centralConn)
                ->where('website_id', $website->id)
                ->orderBy('id')
                ->get();

            $tenantDb = DB::connection('tenant');
            $hasCentralId = $tenantSchema->hasColumn('media', 'central_media_id');
            $hasOriginalName = $tenantSchema->hasColumn('media', 'original_name');
            $hasDisk = $tenantSchema->hasColumn('media', 'disk');
            $hasCaption = $tenantSchema->hasColumn('media', 'caption');
            $hasCollection = $tenantSchema->hasColumn('media', 'collection');
            $hasModelType = $tenantSchema->hasColumn('media', 'model_type');
            $hasModelId = $tenantSchema->hasColumn('media', 'model_id');
            $hasPublicUrl = $tenantSchema->hasColumn('media', 'public_url');

            return $tenantDb->transaction(function () use (
                $tenantDb,
                $website,
                $centralMedia,
                $hasCentralId,
                $hasOriginalName,
                $hasDisk,
                $hasCaption,
                $hasCollection,
                $hasModelType,
                $hasModelId,
                $hasPublicUrl
            ): array {
                $synced = 0;
                $centralIds = [];

                foreach ($centralMedia as $media) {
                    $centralIds[] = (int) $media->id;
                    $publicUrl = $this->styleResolver->resolvePublicAssetUrl($media->file_path);

                    $payload = [
                        'website_id' => $website->id,
                        'file_name' => $media->file_name,
                        'file_path' => $media->file_path,
                        'file_type' => $media->file_type,
                        'mime_type' => $media->mime_type,
                        'file_size' => $media->file_size,
                        'alt_text' => $media->alt_text,
                        'status' => (int) $media->status,
                        'created_at' => $media->created_at ?? now(),
                        'updated_at' => $media->updated_at ?? now(),
                    ];

                    if ($hasCentralId) {
                        $payload['central_media_id'] = $media->id;
                    }
                    if ($hasOriginalName) {
                        $payload['original_name'] = $media->original_name ?? $media->file_name;
                    }
                    if ($hasDisk) {
                        $payload['disk'] = $media->disk ?: 'public';
                    }
                    if ($hasCaption) {
                        $payload['caption'] = $media->caption;
                    }
                    if ($hasCollection) {
                        $payload['collection'] = $media->collection ?: 'default';
                    }
                    if ($hasModelType) {
                        $payload['model_type'] = $media->model_type;
                    }
                    if ($hasModelId) {
                        $payload['model_id'] = $media->model_id;
                    }
                    if ($hasPublicUrl) {
                        $payload['public_url'] = $publicUrl;
                    }

                    $existing = null;
                    if ($hasCentralId) {
                        $existing = $tenantDb->table('media')
                            ->where('central_media_id', $media->id)
                            ->first();
                    }
                    if (! $existing) {
                        $existing = $tenantDb->table('media')
                            ->where('website_id', $website->id)
                            ->where('file_path', $media->file_path)
                            ->first();
                    }

                    if ($existing) {
                        $tenantDb->table('media')->where('id', $existing->id)->update($payload);
                    } else {
                        $tenantDb->table('media')->insert($payload);
                    }

                    $synced++;
                }

                $deleted = 0;
                if ($hasCentralId) {
                    $deleteQuery = $tenantDb->table('media')
                        ->whereNotNull('central_media_id');

                    if (! empty($centralIds)) {
                        $deleteQuery->whereNotIn('central_media_id', $centralIds);
                    }

                    $deleted = $deleteQuery->delete();
                }

                return ['success' => true, 'synced' => $synced, 'deleted' => $deleted];
            });
        } catch (Throwable $e) {
            return [
                'success' => false,
                'synced' => 0,
                'deleted' => 0,
                'error' => $this->sanitizeError($e->getMessage(), $website),
            ];
        }
    }

    /**
     * Synchronize website-level SEO metadata (page_id IS NULL) into tenant DB.
     *
     * @return array{success: bool, synced: int, error?: string}
     */
    public function syncWebsiteMetadata(Website $website): array
    {
        if (! $this->pageSync->configureTenantConnection($website)) {
            return ['success' => false, 'synced' => 0, 'error' => 'Could not connect to tenant DB.'];
        }

        try {
            $tenantSchema = Schema::connection('tenant');
            if (! $tenantSchema->hasTable('metadata')) {
                return ['success' => false, 'synced' => 0, 'error' => 'Tenant database is missing metadata table.'];
            }

            $centralConn = TenantConnection::getCentralConnection();
            $meta = Metadata::on($centralConn)
                ->where('website_id', $website->id)
                ->whereNull('page_id')
                ->first();

            $tenantDb = DB::connection('tenant');
            $hasWebsiteCol = $tenantSchema->hasColumn('metadata', 'website_id');
            $hasCentralMetaCol = $tenantSchema->hasColumn('metadata', 'central_metadata_id');

            return $tenantDb->transaction(function () use (
                $tenantDb,
                $website,
                $meta,
                $hasWebsiteCol,
                $hasCentralMetaCol
            ): array {
                if (! $meta) {
                    $deleteQuery = $tenantDb->table('metadata')->whereNull('page_id');
                    if ($hasWebsiteCol) {
                        $deleteQuery->where('website_id', $website->id);
                    }
                    $deleteQuery->delete();

                    return ['success' => true, 'synced' => 0];
                }

                $payload = [
                    'page_id' => null,
                    'meta_title' => $meta->meta_title,
                    'meta_description' => $meta->meta_description,
                    'canonical_url' => $meta->canonical_url,
                    'robots' => $meta->robots ?: 'index, follow',
                    'og_image' => $meta->og_image,
                    'updated_at' => now(),
                ];

                if ($hasWebsiteCol) {
                    $payload['website_id'] = $website->id;
                }
                if ($hasCentralMetaCol) {
                    $payload['central_metadata_id'] = $meta->id;
                }

                $existing = $tenantDb->table('metadata')
                    ->whereNull('page_id')
                    ->when($hasWebsiteCol, fn ($q) => $q->where('website_id', $website->id))
                    ->first();

                if ($existing) {
                    $tenantDb->table('metadata')->where('id', $existing->id)->update($payload);
                } else {
                    $payload['created_at'] = now();
                    $tenantDb->table('metadata')->insert($payload);
                }

                return ['success' => true, 'synced' => 1];
            });
        } catch (Throwable $e) {
            return [
                'success' => false,
                'synced' => 0,
                'error' => $this->sanitizeError($e->getMessage(), $website),
            ];
        }
    }

    /**
     * Synchronize all active and trashed pages for the website into tenant DB.
     *
     * @return array{success: bool, synced: int, error?: string}
     */
    protected function syncPages(Website $website): array
    {
        $result = $this->pageSync->syncAllPagesForWebsite($website);

        // Ensure any soft-deleted central pages remain soft-deleted in tenant DB too
        $trashedSynced = 0;
        try {
            $trashedPages = $website->pages()->onlyTrashed()->get();
            foreach ($trashedPages as $trashedPage) {
                $this->pageSync->deletePageFromTenant($trashedPage, $website);
                $trashedSynced++;
            }
        } catch (Throwable $e) {
            $result['errors'][] = $e->getMessage();
        }

        if (! empty($result['errors'])) {
            return [
                'success' => false,
                'synced' => $result['synced'] + $trashedSynced,
                'error' => $this->sanitizeError(implode(' | ', $result['errors']), $website),
            ];
        }

        return [
            'success' => true,
            'synced' => $result['synced'] + $trashedSynced,
        ];
    }

    /**
     * Invalidate all central and tenant caches tied to this website.
     *
     * @return array{success: bool, synced: int, error?: string}
     */
    protected function invalidateAllCaches(Website $website): array
    {
        $this->styleResolver->clearWebsiteCache((int) $website->id);
        $this->pageResolution->invalidateWebsitePageCache((int) $website->id);
        $this->domainResolution->clearWebsiteDomainsCache($website);
        $this->publicPayload->invalidateWebsiteCache((int) $website->id);

        try {
            if ($this->pageSync->configureTenantConnection($website) && Schema::connection('tenant')->hasTable('cache')) {
                DB::connection('tenant')->table('cache')->delete();
            }
        } catch (Throwable $e) {
            Log::warning('Tenant DB cache table clear skipped', [
                'website_id' => $website->id,
                'error' => $this->sanitizeError($e->getMessage(), $website),
            ]);
        }

        return ['success' => true, 'synced' => 1];
    }

    protected function lockKey(int $websiteId): string
    {
        return "website_sync_lock_{$websiteId}";
    }

    protected function inferSettingType(?string $value): string
    {
        if ($value === null) {
            return 'null';
        }

        $trimmed = trim($value);
        if (in_array(strtolower($trimmed), ['true', 'false'], true)) {
            return 'boolean';
        }

        if (is_numeric($trimmed)) {
            return str_contains($trimmed, '.') ? 'float' : 'integer';
        }

        if (str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[')) {
            json_decode($trimmed);
            if (json_last_error() === JSON_ERROR_NONE) {
                return 'json';
            }
        }

        return 'string';
    }

    /**
     * @param  array<string, mixed>  $modules
     */
    protected function recordFailure(Website $website, string $status, string $error, array $modules): void
    {
        $safeError = $this->sanitizeError($error, $website);

        $website->forceFill([
            'sync_status' => $status,
            'last_synced_at' => now(),
            'last_sync_error' => $safeError,
            'last_sync_summary' => $modules,
        ])->save();

        Log::error('Website Publish / Sync All completed with errors', [
            'website_id' => $website->id,
            'status' => $status,
            'error' => $safeError,
        ]);
    }

    protected function sanitizeError(string $message, Website $website): string
    {
        $rawPassword = $website->databaseConnection?->password;

        return $this->driverManager->sanitizeErrorMessage($message, $rawPassword);
    }
}
