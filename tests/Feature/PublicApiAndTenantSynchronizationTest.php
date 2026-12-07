<?php

namespace Tests\Feature;

use App\Http\Middleware\TenantConnection;
use App\Models\Customer;
use App\Models\Domain;
use App\Models\Media;
use App\Models\Metadata;
use App\Models\Page;
use App\Models\PageSection;
use App\Models\Setting;
use App\Models\Template;
use App\Models\Theme;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteDatabaseConnection;
use App\Models\WebsiteThemeSetting;
use App\Services\PageSyncService;
use App\Services\SyncTokenService;
use App\Services\TenantSyncOrchestrator;
use Database\Seeders\ThemeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicApiAndTenantSynchronizationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Customer $customer;

    /**
     * @var list<string>
     */
    protected array $tenantDbPaths = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ThemeSeeder::class);

        $this->admin = User::factory()->create();
        $this->customer = Customer::factory()->create();
    }

    protected function tearDown(): void
    {
        DB::purge('tenant');

        foreach ($this->tenantDbPaths as $path) {
            if (File::exists($path)) {
                File::delete($path);
            }
        }

        parent::tearDown();
    }

    /**
     * Create a website with primary domain and migrated SQLite tenant DB.
     *
     * @return array{website: Website, domain: Domain, dbPath: string}
     */
    protected function createSyncedWebsite(string $domainName, ?Theme $theme = null, ?Template $template = null, int $status = 1, int $domainStatus = 1): array
    {
        $testDir = storage_path('framework/testing');
        if (! File::exists($testDir)) {
            File::makeDirectory($testDir, 0755, true);
        }

        $safeFile = preg_replace('/[^a-zA-Z0-9_]/', '_', $domainName).'_'.uniqid().'.sqlite';
        $dbPath = "{$testDir}/{$safeFile}";
        touch($dbPath);
        $this->tenantDbPaths[] = $dbPath;

        $template ??= Template::firstOrCreate(
            ['slug' => 'business'],
            [
                'template_name' => 'Business Standard',
                'category' => 'business',
                'status' => 1,
            ]
        );

        $theme ??= Theme::where('slug', 'modern')->firstOrFail();

        $website = Website::create([
            'customer_id' => $this->customer->id,
            'template_id' => $template->id,
            'website_name' => 'Site '.strtoupper(substr(md5($domainName), 0, 5)),
            'domain' => $domainName,
            'description' => 'Public description for '.$domainName,
            'provider' => 'cloud',
            'status' => $status,
            'provisioning_status' => 'provisioned',
        ]);

        $domain = Domain::create([
            'tenant_id' => $website->id,
            'domain' => $domainName,
            'protocol' => Domain::PROTOCOL_HTTPS,
            'is_primary' => true,
            'verified_at' => now(),
            'status' => $domainStatus,
        ]);

        WebsiteThemeSetting::create([
            'website_id' => $website->id,
            'theme_id' => $theme->id,
            'setting_key' => 'active_theme',
            'setting_value' => 'active',
        ]);

        WebsiteDatabaseConnection::create([
            'website_id' => $website->id,
            'driver' => 'sqlite',
            'host' => '127.0.0.1',
            'port' => 3306,
            'database' => $dbPath,
            'username' => 'root',
            'password' => '',
        ]);

        TenantConnection::configure($website);
        Artisan::call('migrate', [
            '--path' => 'database/tenant_migrations',
            '--database' => 'tenant',
            '--force' => true,
        ]);

        return [
            'website' => $website,
            'domain' => $domain,
            'dbPath' => $dbPath,
        ];
    }

    // -------------------------------------------------------------------------
    // 1. Public API (/api/v1/site, /api/v1/theme, /api/v1/settings)
    // -------------------------------------------------------------------------

    public function test_public_api_site_theme_and_settings_expose_sanitized_configuration_for_two_websites(): void
    {
        Storage::fake('public');

        $modern = Theme::where('slug', 'modern')->firstOrFail();
        $gothic = Theme::where('slug', 'gothic')->firstOrFail();

        $a = $this->createSyncedWebsite('alpha-api.test', $modern);
        $b = $this->createSyncedWebsite('beta-api.test', $gothic);

        $siteA = $a['website'];
        $siteB = $b['website'];

        $logoA = UploadedFile::fake()->image('alpha-logo.png', 160, 48)->store("websites/{$siteA->id}/media", 'public');
        $faviconA = UploadedFile::fake()->image('alpha-fav.png', 32, 32)->store("websites/{$siteA->id}/media", 'public');

        WebsiteThemeSetting::create([
            'website_id' => $siteA->id,
            'theme_id' => $modern->id,
            'setting_key' => 'primary_color',
            'setting_value' => '#0ea5e9',
        ]);
        WebsiteThemeSetting::create([
            'website_id' => $siteA->id,
            'theme_id' => $modern->id,
            'setting_key' => 'button_border_radius',
            'setting_value' => '14px',
        ]);
        WebsiteThemeSetting::create([
            'website_id' => $siteA->id,
            'theme_id' => $modern->id,
            'setting_key' => 'logo',
            'setting_value' => 'storage/'.$logoA,
        ]);
        WebsiteThemeSetting::create([
            'website_id' => $siteA->id,
            'theme_id' => $modern->id,
            'setting_key' => 'favicon',
            'setting_value' => 'storage/'.$faviconA,
        ]);
        WebsiteThemeSetting::create([
            'website_id' => $siteA->id,
            'theme_id' => $modern->id,
            'setting_key' => 'custom_css',
            'setting_value' => '.alpha-banner { border-radius: 12px; }',
        ]);

        WebsiteThemeSetting::create([
            'website_id' => $siteB->id,
            'theme_id' => $gothic->id,
            'setting_key' => 'primary_color',
            'setting_value' => '#9f1239',
        ]);

        Setting::create([
            'website_id' => $siteA->id,
            'setting_key' => 'contact_email',
            'setting_value' => 'hello@alpha-api.test',
            'type' => 'string',
            'group' => 'contact',
            'is_public' => true,
        ]);
        Setting::create([
            'website_id' => $siteA->id,
            'setting_key' => 'social_links',
            'setting_value' => json_encode(['twitter' => 'https://x.com/alpha']),
            'type' => 'json',
            'group' => 'social',
            'is_public' => true,
        ]);
        Setting::create([
            'website_id' => $siteA->id,
            'setting_key' => 'maintenance_mode',
            'setting_value' => '0',
            'type' => 'boolean',
            'group' => 'general',
            'is_public' => true,
        ]);
        Setting::create([
            'website_id' => $siteA->id,
            'setting_key' => 'stripe_webhook_secret',
            'setting_value' => 'whsec_top_secret_value',
            'type' => 'string',
            'group' => 'private',
            'is_public' => false,
        ]);
        $siteA->setProvisioningError('SQLSTATE internal error password_check');

        Metadata::create([
            'website_id' => $siteA->id,
            'page_id' => null,
            'meta_title' => 'Alpha SEO Title',
            'meta_description' => 'Alpha SEO Description',
            'canonical_url' => 'https://alpha-api.test/',
            'robots' => 'index, follow',
        ]);

        // Unified /api/v1/site ignores spoofed website_id query param and resolves via domain
        $siteResp = $this->getJson("/api/v1/site?domain=alpha-api.test&website_id={$siteB->id}");
        $siteResp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.website.name', $siteA->website_name)
            ->assertJsonPath('data.website.description', 'Public description for alpha-api.test')
            ->assertJsonPath('data.theme.slug', 'modern')
            ->assertJsonPath('data.theme.colors.primary', '#0ea5e9')
            ->assertJsonPath('data.theme.buttons.border_radius', '14px')
            ->assertJsonPath('data.theme.custom_css', '.alpha-banner { border-radius: 12px; }')
            ->assertJsonPath('data.settings.contact_email', 'hello@alpha-api.test')
            ->assertJsonPath('data.settings.social_links.twitter', 'https://x.com/alpha')
            ->assertJsonPath('data.settings.maintenance_mode', false)
            ->assertJsonPath('data.seo.meta_title', 'Alpha SEO Title')
            ->assertJsonStructure([
                'success',
                'data' => [
                    'website' => ['name', 'description', 'domain', 'url'],
                    'theme' => ['id', 'name', 'slug', 'type', 'colors', 'typography', 'buttons', 'navbar', 'layout', 'background', 'custom_css'],
                    'settings',
                    'seo',
                    'assets' => ['logo', 'favicon'],
                ],
            ]);

        $rawSiteContent = $siteResp->getContent();
        $this->assertStringContainsString('/storage/websites/'.$siteA->id.'/media/', (string) $siteResp->json('data.assets.logo'));
        $this->assertStringContainsString('/storage/websites/'.$siteA->id.'/media/', (string) $siteResp->json('data.assets.favicon'));
        $this->assertStringNotContainsString('whsec_top_secret_value', $rawSiteContent);
        $this->assertStringNotContainsString('password_check', $rawSiteContent);
        $this->assertStringNotContainsString('sync_token_hash', $rawSiteContent);
        $this->assertArrayNotHasKey('stripe_webhook_secret', $siteResp->json('data.settings'));
        $this->assertArrayNotHasKey('provisioning_error', $siteResp->json('data.settings'));

        // Separate /api/v1/theme and /api/v1/settings endpoints
        $this->getJson('/api/v1/theme', ['X-Website-Domain' => 'beta-api.test'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.slug', 'gothic')
            ->assertJsonPath('data.colors.primary', '#9f1239');

        $this->getJson('/api/v1/settings', ['X-Website-Domain' => 'alpha-api.test'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.settings.contact_email', 'hello@alpha-api.test')
            ->assertJsonMissing(['stripe_webhook_secret' => 'whsec_top_secret_value']);

        // Reject unknown and inactive domains/websites
        $this->getJson('/api/v1/site', ['X-Website-Domain' => 'missing-api.test'])->assertNotFound();

        $siteB->update(['status' => 0]);
        $this->getJson('/api/v1/theme', ['X-Website-Domain' => 'beta-api.test'])->assertNotFound();
    }

    public function test_public_api_caches_responses_and_invalidates_on_changes(): void
    {
        $modern = Theme::where('slug', 'modern')->firstOrFail();
        $a = $this->createSyncedWebsite('cache-api.test', $modern);
        $site = $a['website'];

        Setting::create([
            'website_id' => $site->id,
            'setting_key' => 'tagline',
            'setting_value' => 'Initial Tagline',
            'is_public' => true,
        ]);

        $this->getJson('/api/v1/site?domain=cache-api.test')
            ->assertOk()
            ->assertJsonPath('data.settings.tagline', 'Initial Tagline');

        Setting::where('website_id', $site->id)
            ->where('setting_key', 'tagline')
            ->firstOrFail()
            ->update(['setting_value' => 'Updated Tagline']);

        $this->getJson('/api/v1/site?domain=cache-api.test')
            ->assertOk()
            ->assertJsonPath('data.settings.tagline', 'Updated Tagline');
    }

    // -------------------------------------------------------------------------
    // 2. Tenant Synchronization: ThemeSettings, Settings, Media
    // -------------------------------------------------------------------------

    public function test_theme_settings_sync_idempotency_updates_and_deletes_in_tenant_db(): void
    {
        $modern = Theme::where('slug', 'modern')->firstOrFail();
        $a = $this->createSyncedWebsite('theme-sync.test', $modern);
        $site = $a['website'];

        $colorSetting = WebsiteThemeSetting::create([
            'website_id' => $site->id,
            'theme_id' => $modern->id,
            'setting_key' => 'primary_color',
            'setting_value' => '#2563eb',
        ]);
        $jsonSetting = WebsiteThemeSetting::create([
            'website_id' => $site->id,
            'theme_id' => $modern->id,
            'setting_key' => 'appearance_config',
            'setting_value' => json_encode(['palette' => ['primary' => '#2563eb']]),
        ]);

        /** @var TenantSyncOrchestrator $orchestrator */
        $orchestrator = app(TenantSyncOrchestrator::class);

        $first = $orchestrator->syncThemeSettings($site);
        $this->assertTrue($first['success']);
        $this->assertSame(3, $first['synced']);

        // Repeated sync must not create duplicates
        $second = $orchestrator->syncThemeSettings($site);
        $this->assertTrue($second['success']);

        TenantConnection::configure($site);
        $this->assertSame(3, DB::connection('tenant')->table('website_theme_settings')->count());

        // Update and delete in central DB -> re-sync updates & prunes removed central rows
        $colorSetting->update(['setting_value' => '#dc2626']);
        $jsonSetting->delete();

        // Add tenant-only theme record (no central_theme_setting_id) -> must be preserved
        DB::connection('tenant')->table('website_theme_settings')->insert([
            'website_id' => $site->id,
            'theme_id' => null,
            'central_theme_setting_id' => null,
            'setting_key' => 'tenant_local_override',
            'setting_value' => 'keep-me',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $orchestrator->syncThemeSettings($site);
        TenantConnection::configure($site);

        $this->assertSame('#dc2626', DB::connection('tenant')->table('website_theme_settings')->where('central_theme_setting_id', $colorSetting->id)->value('setting_value'));
        $this->assertNull(DB::connection('tenant')->table('website_theme_settings')->where('central_theme_setting_id', $jsonSetting->id)->first());
        $this->assertSame('keep-me', DB::connection('tenant')->table('website_theme_settings')->where('setting_key', 'tenant_local_override')->value('setting_value'));
    }

    public function test_settings_sync_preserves_types_visibility_and_tenant_only_settings(): void
    {
        $a = $this->createSyncedWebsite('settings-sync.test');
        $site = $a['website'];

        $sJson = Setting::create([
            'website_id' => $site->id,
            'setting_key' => 'feature_flags',
            'setting_value' => json_encode(['chat' => true, 'beta' => false]),
            'type' => 'json',
            'group' => 'features',
            'is_public' => true,
        ]);
        $sPrivate = Setting::create([
            'website_id' => $site->id,
            'setting_key' => 'crm_api_key',
            'setting_value' => 'secret_123',
            'type' => 'string',
            'group' => 'integrations',
            'is_public' => false,
        ]);
        $sNull = Setting::create([
            'website_id' => $site->id,
            'setting_key' => 'optional_banner',
            'setting_value' => null,
            'type' => 'null',
            'group' => 'general',
            'is_public' => true,
        ]);

        // Seed a tenant-only setting BEFORE sync (and another with same key as a new central setting)
        TenantConnection::configure($site);
        DB::connection('tenant')->table('settings')->insert([
            [
                'website_id' => $site->id,
                'central_setting_id' => null,
                'setting_key' => 'tenant_only_flag',
                'setting_value' => 'local-only-value',
                'type' => 'string',
                'group' => 'tenant',
                'is_public' => 0,
                'source' => 'tenant',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'website_id' => $site->id,
                'central_setting_id' => null,
                'setting_key' => 'protected_tenant_key',
                'setting_value' => 'do-not-overwrite',
                'type' => 'string',
                'group' => 'tenant',
                'is_public' => 1,
                'source' => 'tenant',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        Setting::create([
            'website_id' => $site->id,
            'setting_key' => 'protected_tenant_key',
            'setting_value' => 'central-attempt',
            'type' => 'string',
            'group' => 'general',
            'is_public' => true,
        ]);

        $orchestrator = app(TenantSyncOrchestrator::class);
        $res = $orchestrator->syncSettings($site);
        $this->assertTrue($res['success']);

        // Repeated sync idempotency check
        $orchestrator->syncSettings($site);
        TenantConnection::configure($site);

        $syncedJson = DB::connection('tenant')->table('settings')->where('central_setting_id', $sJson->id)->first();
        $this->assertNotNull($syncedJson);
        $this->assertSame('json', $syncedJson->type);
        $this->assertSame('features', $syncedJson->group);
        $this->assertSame(1, (int) $syncedJson->is_public);
        $this->assertSame('central', $syncedJson->source);

        $syncedPrivate = DB::connection('tenant')->table('settings')->where('central_setting_id', $sPrivate->id)->first();
        $this->assertNotNull($syncedPrivate);
        $this->assertSame(0, (int) $syncedPrivate->is_public);

        $syncedNull = DB::connection('tenant')->table('settings')->where('central_setting_id', $sNull->id)->first();
        $this->assertNotNull($syncedNull);
        $this->assertNull($syncedNull->setting_value);

        // Tenant-only settings must never be overwritten or deleted
        $this->assertSame('local-only-value', DB::connection('tenant')->table('settings')->where('setting_key', 'tenant_only_flag')->value('setting_value'));
        $this->assertSame('do-not-overwrite', DB::connection('tenant')->table('settings')->where('setting_key', 'protected_tenant_key')->value('setting_value'));

        // Deleting central setting removes it from tenant without touching tenant-only records
        $sJson->delete();
        $orchestrator->syncSettings($site);
        TenantConnection::configure($site);

        $this->assertNull(DB::connection('tenant')->table('settings')->where('central_setting_id', $sJson->id)->first());
        $this->assertSame('local-only-value', DB::connection('tenant')->table('settings')->where('setting_key', 'tenant_only_flag')->value('setting_value'));
    }

    public function test_media_sync_handles_metadata_duplicates_deletions_and_shared_file_safety(): void
    {
        Storage::fake('public');

        $a = $this->createSyncedWebsite('media-sync-a.test');
        $b = $this->createSyncedWebsite('media-sync-b.test');
        $siteA = $a['website'];
        $siteB = $b['website'];

        $storedPath = UploadedFile::fake()->image('hero.png', 800, 600)->store('shared/media', 'public');

        $mediaA = Media::create([
            'website_id' => $siteA->id,
            'file_name' => 'hero.png',
            'original_name' => 'Hero Original.png',
            'file_path' => $storedPath,
            'disk' => 'public',
            'file_type' => 'image',
            'mime_type' => 'image/png',
            'file_size' => 12345,
            'alt_text' => 'Hero Banner',
            'caption' => 'Main hero caption',
            'collection' => 'banners',
            'model_type' => Website::class,
            'model_id' => $siteA->id,
            'status' => 1,
        ]);

        // Another website references the exact same physical file path
        Media::create([
            'website_id' => $siteB->id,
            'file_name' => 'hero-copy.png',
            'file_path' => $storedPath,
            'disk' => 'public',
            'file_type' => 'image',
            'mime_type' => 'image/png',
            'file_size' => 12345,
            'status' => 1,
        ]);

        $orchestrator = app(TenantSyncOrchestrator::class);
        $orchestrator->syncMedia($siteA);
        $orchestrator->syncMedia($siteA);

        TenantConnection::configure($siteA);
        $this->assertSame(1, DB::connection('tenant')->table('media')->where('central_media_id', $mediaA->id)->count());

        $tenantMedia = DB::connection('tenant')->table('media')->where('central_media_id', $mediaA->id)->first();
        $this->assertSame('Hero Original.png', $tenantMedia->original_name);
        $this->assertSame('banners', $tenantMedia->collection);
        $this->assertSame('Main hero caption', $tenantMedia->caption);
        $this->assertStringContainsString('/storage/shared/media/', (string) $tenantMedia->public_url);

        // Deleting mediaA via WebsiteMediaController must remove DB record + tenant row on sync,
        // yet MUST preserve physical file because siteB still references $storedPath
        $this->actingAs($this->admin)
            ->delete(route('websites.media.destroy', [$siteA, $mediaA]))
            ->assertRedirect();

        Storage::disk('public')->assertExists($storedPath);

        $orchestrator->syncMedia($siteA);
        TenantConnection::configure($siteA);
        $this->assertNull(DB::connection('tenant')->table('media')->where('central_media_id', $mediaA->id)->first());
    }

    // -------------------------------------------------------------------------
    // 3. PageSyncService::syncFromCodeBaseHub() & Multi-Website Isolation
    // -------------------------------------------------------------------------

    public function test_sync_from_codebasehub_maps_metadata_handles_legacy_pages_and_prevents_duplicates(): void
    {
        $modern = Theme::where('slug', 'modern')->firstOrFail();
        $a = $this->createSyncedWebsite('pages-alpha.test', $modern);
        $b = $this->createSyncedWebsite('pages-beta.test', $modern);

        $siteA = $a['website'];
        $siteB = $b['website'];

        /** @var PageSyncService $pageSync */
        $pageSync = app(PageSyncService::class);

        // 1. Legacy page present in tenant A before central_page_id was attached
        TenantConnection::configure($siteA);
        DB::connection('tenant')->table('pages')->insert([
            'website_id' => $siteA->id,
            'central_page_id' => null,
            'title' => 'Old Legacy About',
            'slug' => 'about',
            'page_type' => 'standard',
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Create central pages WITHOUT triggering observer auto-sync so we test syncFromCodeBaseHub directly
        [$centralPageA, $centralPageB] = PageSyncService::withoutSyncing(function () use ($siteA, $siteB) {
            $pageA = Page::create([
                'website_id' => $siteA->id,
                'template_id' => $siteA->template_id,
                'title' => 'About Alpha',
                'slug' => 'about',
                'page_type' => 'landing',
                'is_homepage' => false,
                'status' => 1,
                'content' => 'Alpha story body',
                'meta_title' => 'About Alpha SEO',
                'meta_description' => 'Alpha meta desc',
                'canonical_url' => 'https://pages-alpha.test/about',
                'og_image' => 'storage/alpha-og.jpg',
                'is_indexable' => false,
                'sort_order' => 2,
            ]);
            PageSection::create([
                'page_id' => $pageA->id,
                'section_name' => 'about-main',
                'section_type' => 'about',
                'content' => ['heading' => 'Who Alpha Is'],
                'sort_order' => 1,
                'status' => 1,
            ]);
            Metadata::create([
                'website_id' => $siteA->id,
                'page_id' => $pageA->id,
                'meta_title' => 'About Alpha Metadata',
                'meta_description' => 'About Alpha Meta Desc',
                'canonical_url' => 'https://pages-alpha.test/about',
                'robots' => 'noindex, follow',
                'og_image' => 'storage/alpha-og.jpg',
            ]);

            $pageB = Page::create([
                'website_id' => $siteB->id,
                'template_id' => $siteB->template_id,
                'title' => 'About Beta',
                'slug' => 'about',
                'page_type' => 'standard',
                'is_homepage' => false,
                'status' => 1,
                'content' => 'Beta story body',
            ]);

            return [$pageA, $pageB];
        });

        TenantConnection::configure($siteA);
        $this->assertTrue($pageSync->syncFromCodeBaseHub($centralPageA->fresh()));
        // Running a second time with updated title must update existing record without duplicating
        PageSyncService::withoutSyncing(fn () => $centralPageA->update(['title' => 'About Alpha v2']));
        $this->assertTrue($pageSync->syncFromCodeBaseHub($centralPageA->fresh()));

        TenantConnection::configure($siteA);
        $tenantPagesA = DB::connection('tenant')->table('pages')->where('slug', 'about')->get();
        $this->assertCount(1, $tenantPagesA);
        $rowA = $tenantPagesA->first();
        $this->assertSame($centralPageA->id, (int) $rowA->central_page_id);
        $this->assertSame('About Alpha v2', $rowA->title);
        $this->assertSame('About Alpha Metadata', $rowA->meta_title);
        $this->assertSame($siteA->template_id, (int) $rowA->template_id);
        $this->assertSame('business', $rowA->template_slug);
        $this->assertSame(0, (int) $rowA->is_indexable);

        $tenantMetaA = DB::connection('tenant')->table('metadata')->where('page_id', $rowA->id)->first();
        $this->assertNotNull($tenantMetaA);
        $this->assertSame('noindex, follow', $tenantMetaA->robots);

        // Website B's /about syncs strictly into Website B's tenant DB without affecting Website A
        TenantConnection::configure($siteB);
        $this->assertTrue($pageSync->syncFromCodeBaseHub($centralPageB->fresh()));
        $rowB = DB::connection('tenant')->table('pages')->where('slug', 'about')->first();
        $this->assertSame('About Beta', $rowB->title);
        $this->assertSame($centralPageB->id, (int) $rowB->central_page_id);
    }

    // -------------------------------------------------------------------------
    // 4. Secure POST /api/websites/{website}/sync-page
    // -------------------------------------------------------------------------

    public function test_sync_page_endpoint_enforces_bearer_auth_rotation_revocation_validation_and_rate_limiting(): void
    {
        $a = $this->createSyncedWebsite('auth-sync-a.test');
        $b = $this->createSyncedWebsite('auth-sync-b.test');
        $siteA = $a['website'];
        $siteB = $b['website'];

        /** @var SyncTokenService $tokenService */
        $tokenService = app(SyncTokenService::class);
        $tokenA = $tokenService->generate($siteA);
        $tokenB = $tokenService->generate($siteB);

        // Token must never be returned as raw plaintext on the website model JSON
        $this->assertArrayNotHasKey('sync_token_hash', $siteA->fresh()->toArray());
        $this->assertNotSame($tokenA, $siteA->fresh()->sync_token_hash);

        $payload = [
            'action' => 'save',
            'page' => [
                'title' => 'Remote Blog Post',
                'slug' => 'remote-blog',
                'status' => 1,
                'content' => 'Created by tenant client',
            ],
        ];

        // Missing token -> 401
        $this->postJson("/api/websites/{$siteA->id}/sync-page", $payload)->assertStatus(401);

        // Invalid token -> 401
        $this->postJson("/api/websites/{$siteA->id}/sync-page", $payload, [
            'Authorization' => 'Bearer cbh_sync_invalid_token_value',
        ])->assertStatus(401);

        // Cross-website token (Site B token against Site A URL) -> 403
        $this->postJson("/api/websites/{$siteA->id}/sync-page", $payload, [
            'Authorization' => "Bearer {$tokenB}",
        ])->assertStatus(403);

        // Invalid payload -> 422
        $this->postJson("/api/websites/{$siteA->id}/sync-page", ['action' => 'invalid'], [
            'Authorization' => "Bearer {$tokenA}",
        ])->assertStatus(422);

        // Valid authenticated sync -> 200
        $this->postJson("/api/websites/{$siteA->id}/sync-page", $payload, [
            'Authorization' => "Bearer {$tokenA}",
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertDatabaseHas('pages', [
            'website_id' => $siteA->id,
            'slug' => 'remote-blog',
            'title' => 'Remote Blog Post',
        ]);

        // Rotate token -> old token rejected, new token accepted
        $rotatedToken = $tokenService->generate($siteA);
        $this->postJson("/api/websites/{$siteA->id}/sync-page", $payload, [
            'Authorization' => "Bearer {$tokenA}",
        ])->assertStatus(401);

        $this->postJson("/api/websites/{$siteA->id}/sync-page", $payload, [
            'Authorization' => "Bearer {$rotatedToken}",
        ])->assertOk();

        // Revoke token -> 401
        $tokenService->revoke($siteA);
        $this->postJson("/api/websites/{$siteA->id}/sync-page", $payload, [
            'Authorization' => "Bearer {$rotatedToken}",
        ])->assertStatus(401);

        // Rate limit check against Site B (fresh counter, 60 allowed per minute -> 61st returns 429)
        for ($i = 0; $i < 60; $i++) {
            $this->postJson("/api/websites/{$siteB->id}/sync-page", $payload, [
                'Authorization' => "Bearer {$tokenB}",
            ])->assertOk();
        }
        $this->postJson("/api/websites/{$siteB->id}/sync-page", $payload, [
            'Authorization' => "Bearer {$tokenB}",
        ])->assertStatus(429);
    }

    // -------------------------------------------------------------------------
    // 5. One-Click Publish / Sync All & Bidirectional Conflict Handling
    // -------------------------------------------------------------------------

    public function test_publish_sync_all_orchestrates_modules_handles_partial_failures_and_prevents_concurrency(): void
    {
        Storage::fake('public');

        $modern = Theme::where('slug', 'modern')->firstOrFail();
        $a = $this->createSyncedWebsite('publish-all.test', $modern);
        $site = $a['website'];

        WebsiteThemeSetting::create([
            'website_id' => $site->id,
            'theme_id' => $modern->id,
            'setting_key' => 'primary_color',
            'setting_value' => '#7c3aed',
        ]);
        Setting::create([
            'website_id' => $site->id,
            'setting_key' => 'contact_email',
            'setting_value' => 'team@publish-all.test',
            'is_public' => true,
        ]);
        Media::create([
            'website_id' => $site->id,
            'file_name' => 'logo.png',
            'file_path' => 'websites/'.$site->id.'/media/logo.png',
            'file_type' => 'image',
            'mime_type' => 'image/png',
            'file_size' => 2048,
            'status' => 1,
        ]);
        Metadata::create([
            'website_id' => $site->id,
            'page_id' => null,
            'meta_title' => 'Publish All Site SEO',
            'meta_description' => 'Full sync description',
        ]);
        $home = Page::create([
            'website_id' => $site->id,
            'template_id' => $site->template_id,
            'title' => 'Welcome Home',
            'slug' => 'home',
            'page_type' => 'landing',
            'is_homepage' => true,
            'status' => 1,
        ]);

        // Guest blocked from Publish/Sync All
        $this->post(route('websites.publish_sync', $site))->assertRedirect(route('login'));

        // Authorized admin runs Publish / Sync All
        $this->actingAs($this->admin)
            ->post(route('websites.publish_sync', $site))
            ->assertRedirect(route('websites.show', $site))
            ->assertSessionHas('success');

        $site->refresh();
        $this->assertSame('completed', $site->sync_status);
        $this->assertNotNull($site->last_synced_at);

        TenantConnection::configure($site);
        $this->assertTrue(DB::connection('tenant')->table('website_theme_settings')->where('setting_key', 'primary_color')->exists());
        $this->assertTrue(DB::connection('tenant')->table('settings')->where('setting_key', 'contact_email')->exists());
        $this->assertTrue(DB::connection('tenant')->table('media')->where('file_name', 'logo.png')->exists());
        $this->assertTrue(DB::connection('tenant')->table('metadata')->whereNull('page_id')->exists());
        $this->assertTrue(DB::connection('tenant')->table('pages')->where('central_page_id', $home->id)->exists());

        // Concurrent duplicate lock check
        $lock = Cache::lock("website_sync_lock_{$site->id}", 60);
        $this->assertTrue($lock->get());
        try {
            $this->actingAs($this->admin)
                ->post(route('websites.publish_sync', $site))
                ->assertRedirect(route('websites.show', $site))
                ->assertSessionHas('warning');
        } finally {
            $lock->release();
        }

        // Partial failure when tenant media table is missing -> never reports success, never leaks DB password
        $site->databaseConnection->update(['password' => 'top_secret_db_pw']);
        Schema::connection('tenant')->dropIfExists('media');

        $this->actingAs($this->admin)
            ->post(route('websites.publish_sync', $site))
            ->assertRedirect(route('websites.show', $site))
            ->assertSessionHas('error');

        $site->refresh();
        $this->assertContains($site->sync_status, ['partial', 'failed']);
        $this->assertStringNotContainsString('top_secret_db_pw', (string) $site->last_sync_error);
    }

    public function test_bidirectional_sync_enforces_ownership_and_rejects_stale_conflicts(): void
    {
        $a = $this->createSyncedWebsite('bidir-sync.test');
        $site = $a['website'];
        $token = app(SyncTokenService::class)->generate($site);

        $page = Page::create([
            'website_id' => $site->id,
            'template_id' => $site->template_id,
            'title' => 'Central Updated Title',
            'slug' => 'services',
            'page_type' => 'standard',
            'status' => 1,
            'content' => 'Central authoritative content',
        ]);

        // Stale tenant timestamp trying to overwrite newer central edit -> 409 Conflict
        $staleResponse = $this->postJson("/api/websites/{$site->id}/sync-page", [
            'action' => 'save',
            'page' => [
                'central_page_id' => $page->id,
                'slug' => 'services',
                'title' => 'Stale Tenant Title',
                'website_id' => 999999,
                'updated_at' => now()->subHour()->toIso8601String(),
            ],
        ], [
            'Authorization' => "Bearer {$token}",
        ]);

        $staleResponse->assertStatus(409)
            ->assertJsonPath('success', false);
        $this->assertSame('Central Updated Title', $page->fresh()->title);

        // Fresh tenant edit updates central cleanly AND preserves central-owned website_id
        $freshResponse = $this->postJson("/api/websites/{$site->id}/sync-page", [
            'action' => 'save',
            'page' => [
                'central_page_id' => $page->id,
                'slug' => 'services',
                'title' => 'Fresh Tenant Title',
                'website_id' => 999999,
                'meta_title' => 'Fresh Tenant SEO',
                'updated_at' => now()->addMinutes(10)->toIso8601String(),
            ],
        ], [
            'Authorization' => "Bearer {$token}",
        ]);

        $freshResponse->assertOk()->assertJsonPath('success', true);
        $freshPage = $page->fresh();
        $this->assertSame('Fresh Tenant Title', $freshPage->title);
        $this->assertSame('Fresh Tenant SEO', $freshPage->meta_title);
        $this->assertSame($site->id, (int) $freshPage->website_id);
    }
}
