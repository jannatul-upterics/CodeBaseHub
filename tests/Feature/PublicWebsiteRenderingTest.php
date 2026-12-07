<?php

namespace Tests\Feature;

use App\Http\Middleware\TenantConnection;
use App\Models\Customer;
use App\Models\Domain;
use App\Models\Metadata;
use App\Models\Page;
use App\Models\PageSection;
use App\Models\Template;
use App\Models\Theme;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteDatabaseConnection;
use App\Models\WebsiteThemeSetting;
use App\Services\PageSyncService;
use Database\Seeders\TemplateSeeder;
use Database\Seeders\ThemeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicWebsiteRenderingTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Customer $customer;

    /** @var list<string> */
    protected array $tempSqlitePaths = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->customer = Customer::factory()->create();
        $this->seed([ThemeSeeder::class, TemplateSeeder::class]);
    }

    protected function tearDown(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }

        DB::purge('tenant');

        foreach ($this->tempSqlitePaths as $path) {
            if (File::exists($path)) {
                File::delete($path);
            }
        }

        parent::tearDown();
    }

    /**
     * Provision a Website with a Domain, isolated SQLite tenant database schema, and active Theme.
     */
    protected function createPublicWebsite(
        string $domainName,
        ?Theme $theme = null,
        ?Template $template = null,
        int $websiteStatus = 1,
        int $domainStatus = 1,
        bool $verified = true,
        bool $withDatabase = true
    ): Website {
        $website = Website::factory()->create([
            'customer_id' => $this->customer->id,
            'template_id' => $template?->id,
            'website_name' => 'Site '.strtoupper(substr(md5($domainName), 0, 5)),
            'domain' => $domainName,
            'description' => 'Description for '.$domainName,
            'status' => $websiteStatus,
            'provisioning_status' => $withDatabase ? 'provisioned' : 'pending',
        ]);

        Domain::create([
            'tenant_id' => $website->id,
            'domain' => $domainName,
            'protocol' => Domain::PROTOCOL_HTTPS,
            'is_primary' => true,
            'verified_at' => $verified ? now() : null,
            'ssl_enabled' => $verified,
            'status' => $domainStatus,
        ]);

        if ($theme) {
            WebsiteThemeSetting::create([
                'website_id' => $website->id,
                'theme_id' => $theme->id,
                'setting_key' => 'active_theme',
                'setting_value' => 'active',
            ]);
        }

        if ($withDatabase) {
            $testDir = storage_path('framework/testing/public_render_dbs');
            if (! File::exists($testDir)) {
                File::makeDirectory($testDir, 0755, true);
            }

            $sqlitePath = "{$testDir}/site_".md5($domainName.microtime(true).uniqid('', true)).'.sqlite';
            touch($sqlitePath);
            $this->tempSqlitePaths[] = $sqlitePath;

            TenantConnection::configureRaw('sqlite', '127.0.0.1', 3306, $sqlitePath, 'root', '');

            Schema::connection('tenant')->create('pages', function ($table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('website_id')->nullable();
                $table->unsignedBigInteger('central_page_id')->nullable();
                $table->unsignedBigInteger('tenant_page_id')->nullable();
                $table->unsignedBigInteger('template_id')->nullable();
                $table->string('template_slug')->nullable();
                $table->string('title');
                $table->string('slug')->unique();
                $table->string('page_type')->default('standard');
                $table->boolean('is_homepage')->default(false);
                $table->tinyInteger('status')->default(1);
                $table->longText('content')->nullable();
                $table->string('meta_title')->nullable();
                $table->text('meta_description')->nullable();
                $table->string('canonical_url')->nullable();
                $table->string('og_image')->nullable();
                $table->longText('sections_data')->nullable();
                $table->string('sync_hash', 64)->nullable();
                $table->integer('sort_order')->default(0);
                $table->boolean('is_indexable')->default(true);
                $table->timestamps();
                $table->softDeletes();
            });

            Schema::connection('tenant')->create('page_sections', function ($table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('page_id');
                $table->unsignedBigInteger('central_section_id')->nullable();
                $table->string('section_name');
                $table->string('section_type');
                $table->longText('content')->nullable();
                $table->integer('sort_order')->default(0);
                $table->tinyInteger('status')->default(1);
                $table->timestamps();
            });

            Schema::connection('tenant')->create('metadata', function ($table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('website_id')->nullable();
                $table->unsignedBigInteger('page_id')->nullable();
                $table->string('meta_title')->nullable();
                $table->text('meta_description')->nullable();
                $table->string('canonical_url')->nullable();
                $table->string('robots')->default('index, follow');
                $table->string('og_image')->nullable();
                $table->timestamps();
            });

            DB::purge('tenant');

            WebsiteDatabaseConnection::create([
                'website_id' => $website->id,
                'driver' => 'sqlite',
                'host' => '127.0.0.1',
                'port' => 3306,
                'database' => $sqlitePath,
                'username' => 'root',
                'password' => '',
            ]);
        }

        return $website;
    }

    /**
     * Create a central page with sections and sync it to the website's tenant database.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<array<string, mixed>>  $sections
     */
    protected function createSyncedPage(Website $website, array $attributes = [], array $sections = []): Page
    {
        $page = Page::factory()->create(array_merge([
            'website_id' => $website->id,
            'template_id' => $website->template_id,
            'status' => 1,
            'is_homepage' => false,
            'is_indexable' => true,
        ], $attributes));

        foreach ($sections as $index => $sectionData) {
            PageSection::factory()->create(array_merge([
                'page_id' => $page->id,
                'sort_order' => $index + 1,
                'status' => 1,
            ], $sectionData));
        }

        $page->refresh();
        app(PageSyncService::class)->syncPageToTenant($page, $website);

        return $page;
    }

    // -------------------------------------------------------------------------
    // 1. Domain and Root Routing
    // -------------------------------------------------------------------------

    public function test_central_dashboard_root_continues_working_for_guests_and_admins(): void
    {
        $this->get('http://localhost/')->assertRedirect(route('login'));
        $this->get('http://127.0.0.1/')->assertRedirect(route('login'));

        $this->actingAs($this->admin)
            ->get('http://localhost/')
            ->assertOk()
            ->assertSee('CodeBaseHub')
            ->assertSee('Admin Dashboard');

        $this->actingAs($this->admin)
            ->get('http://127.0.0.1/')
            ->assertOk()
            ->assertSee('Admin Dashboard');
    }

    public function test_registered_domains_resolve_separate_websites_at_root_and_central_routes_are_blocked_on_tenant_domains(): void
    {
        $modern = Theme::where('slug', 'modern')->firstOrFail();
        $gothic = Theme::where('slug', 'gothic')->firstOrFail();

        $siteA = $this->createPublicWebsite('website-a.test', $modern);
        $siteB = $this->createPublicWebsite('website-b.test', $gothic);

        $this->createSyncedPage($siteA, [
            'title' => 'Alpha Homepage',
            'slug' => 'home',
            'is_homepage' => true,
            'content' => 'Welcome to Website Alpha.',
        ]);

        $this->createSyncedPage($siteB, [
            'title' => 'Beta Homepage',
            'slug' => 'home',
            'is_homepage' => true,
            'content' => 'Welcome to Website Beta.',
        ]);

        $respA = $this->get('http://website-a.test/');
        $respA->assertOk();
        $respA->assertSee('Alpha Homepage');
        $respA->assertSee('Welcome to Website Alpha.');
        $respA->assertDontSee('Beta Homepage');
        $respA->assertSee('data-theme="modern"', false);

        $respB = $this->get('http://website-b.test/');
        $respB->assertOk();
        $respB->assertSee('Beta Homepage');
        $respB->assertSee('Welcome to Website Beta.');
        $respB->assertDontSee('Alpha Homepage');
        $respB->assertSee('data-theme="gothic"', false);

        // Tenant domain cannot access central admin routes like /dashboard or /websites
        $this->get('http://website-a.test/dashboard')->assertNotFound();
        $this->get('http://website-a.test/websites')->assertNotFound();

        // Central DB default connection must remain intact after tenant requests
        $this->assertNotEquals('tenant', DB::getDefaultConnection());
        $this->assertDatabaseHas('websites', ['domain' => 'website-a.test']);
    }

    public function test_unknown_domain_cannot_resolve_a_website_and_spoofed_headers_are_ignored_on_public_routes(): void
    {
        $modern = Theme::where('slug', 'modern')->firstOrFail();
        $siteA = $this->createPublicWebsite('website-a.test', $modern);
        $siteB = $this->createPublicWebsite('website-b.test', $modern);

        $this->createSyncedPage($siteA, ['title' => 'Alpha Home', 'slug' => 'home', 'is_homepage' => true]);
        $this->createSyncedPage($siteB, ['title' => 'Beta Secret', 'slug' => 'home', 'is_homepage' => true]);

        // Unknown domain must return 404 and never fall back to Website A or B
        $unknownResp = $this->get('http://unregistered-domain.test/');
        $unknownResp->assertNotFound();
        $unknownResp->assertDontSee('Alpha Home');
        $unknownResp->assertDontSee('Beta Secret');

        // Spoofing X-Tenant-Domain header on public root must NOT leak Website B on Website A's host
        $spoofResp = $this->get('http://website-a.test/', ['X-Tenant-Domain' => 'website-b.test']);
        $spoofResp->assertOk();
        $spoofResp->assertSee('Alpha Home');
        $spoofResp->assertDontSee('Beta Secret');
    }

    // -------------------------------------------------------------------------
    // 2. Homepage, Slug, Template & Section Rendering
    // -------------------------------------------------------------------------

    public function test_homepage_resolution_uses_configured_homepage_and_returns_404_when_missing_or_unflagged(): void
    {
        $modern = Theme::where('slug', 'modern')->firstOrFail();
        $site = $this->createPublicWebsite('no-home.test', $modern);

        // Create a published page with slug 'home' but is_homepage = false
        $this->createSyncedPage($site, [
            'title' => 'Not The Homepage',
            'slug' => 'home',
            'is_homepage' => false,
            'status' => 1,
        ]);

        // Root / must return 404 when no homepage is configured
        $this->get('http://no-home.test/')->assertNotFound();

        // Explicit /home slug still resolves cleanly
        $this->get('http://no-home.test/home')->assertOk()->assertSee('Not The Homepage');

        // Configure a different slug ('welcome') as the homepage
        $this->createSyncedPage($site, [
            'title' => 'Official Welcome Landing',
            'slug' => 'welcome',
            'is_homepage' => true,
            'status' => 1,
        ]);

        $this->get('http://no-home.test/')
            ->assertOk()
            ->assertSee('Official Welcome Landing');
    }

    public function test_identical_slugs_on_different_websites_render_isolated_content_and_trailing_slashes_work(): void
    {
        $modern = Theme::where('slug', 'modern')->firstOrFail();
        $siteA = $this->createPublicWebsite('alpha-pages.test', $modern);
        $siteB = $this->createPublicWebsite('beta-pages.test', $modern);

        $this->createSyncedPage($siteA, [
            'title' => 'About Alpha Inc',
            'slug' => 'about',
            'content' => 'Alpha story body.',
        ]);

        $this->createSyncedPage($siteB, [
            'title' => 'About Beta Corp',
            'slug' => 'about',
            'content' => 'Beta story body.',
        ]);

        $this->get('http://alpha-pages.test/about')
            ->assertOk()
            ->assertSee('About Alpha Inc')
            ->assertSee('Alpha story body.')
            ->assertDontSee('About Beta Corp');

        $this->get('http://alpha-pages.test/about/')
            ->assertOk()
            ->assertSee('About Alpha Inc');

        $this->get('http://beta-pages.test/about')
            ->assertOk()
            ->assertSee('About Beta Corp')
            ->assertSee('Beta story body.')
            ->assertDontSee('About Alpha Inc');
    }

    public function test_pages_render_with_all_six_assigned_templates_and_safe_fallback(): void
    {
        $modern = Theme::where('slug', 'modern')->firstOrFail();
        $site = $this->createPublicWebsite('templates.test', $modern);

        $categories = ['business', 'portfolio', 'agency', 'saas', 'ecommerce', 'editorial'];
        foreach ($categories as $category) {
            $template = Template::where('category', $category)->firstOrFail();
            $this->createSyncedPage($site, [
                'title' => ucfirst($category).' Showcase',
                'slug' => "tpl-{$category}",
                'template_id' => $template->id,
            ]);

            $resp = $this->get("http://templates.test/tpl-{$category}");
            $resp->assertOk();
            $resp->assertSee("data-template=\"templates.{$category}.layout\"", false);
            $resp->assertSee(ucfirst($category).' Showcase');
        }

        // Invalid/unsafe view_path on template fails safely to fallback layout without error
        $badTemplate = Template::factory()->create([
            'template_name' => 'Unsafe Template',
            'slug' => 'unsafe-tpl',
            'view_path' => '../../etc/passwd',
            'category' => 'business',
            'status' => 1,
        ]);

        $this->createSyncedPage($site, [
            'title' => 'Safe Fallback Page',
            'slug' => 'safe-fallback',
            'template_id' => $badTemplate->id,
        ]);

        $this->get('http://templates.test/safe-fallback')
            ->assertOk()
            ->assertSee('Safe Fallback Page');
    }

    public function test_all_13_section_types_render_in_sort_order_and_exclude_hidden_sections(): void
    {
        $modern = Theme::where('slug', 'modern')->firstOrFail();
        $site = $this->createPublicWebsite('sections.test', $modern);

        $sections = [
            ['section_name' => 'Header Nav', 'section_type' => 'header', 'sort_order' => 1, 'content' => ['site_title' => 'Section Brand', 'nav_links' => [['label' => 'Features', 'url' => '#features', 'visible' => true]]]],
            ['section_name' => 'Hero Block', 'section_type' => 'hero', 'sort_order' => 2, 'content' => ['heading' => 'Hero First Heading', 'button_text' => 'Start']],
            ['section_name' => 'About Block', 'section_type' => 'about', 'sort_order' => 3, 'content' => ['heading' => 'About Our Craft']],
            ['section_name' => 'Services Block', 'section_type' => 'services', 'sort_order' => 4, 'content' => ['heading' => 'Our Services', 'items' => [['title' => 'Consulting', 'description' => 'Advisory']]]],
            ['section_name' => 'Features Block', 'section_type' => 'features', 'sort_order' => 5, 'content' => ['heading' => 'Key Features', 'items' => [['title' => 'Speed', 'description' => 'Fast']]]],
            ['section_name' => 'Testimonials Block', 'section_type' => 'testimonials', 'sort_order' => 6, 'content' => ['heading' => 'Client Reviews', 'items' => [['name' => 'Jane Doe', 'content' => 'Great work!', 'rating' => 5]]]],
            ['section_name' => 'Pricing Block', 'section_type' => 'pricing', 'sort_order' => 7, 'content' => ['heading' => 'Simple Pricing', 'items' => [['name' => 'Pro', 'price' => '$49', 'features' => ['Unlimited']]]]],
            ['section_name' => 'FAQ Block', 'section_type' => 'faq', 'sort_order' => 8, 'content' => ['heading' => 'Common Questions', 'items' => [['question' => 'How fast?', 'answer' => 'Instant.']]]],
            ['section_name' => 'CTA Block', 'section_type' => 'cta', 'sort_order' => 9, 'content' => ['heading' => 'Join Today', 'button_text' => 'Sign Up']],
            ['section_name' => 'Contact Block', 'section_type' => 'contact', 'sort_order' => 10, 'content' => ['heading' => 'Reach Out', 'email' => 'team@sections.test']],
            ['section_name' => 'Gallery Block', 'section_type' => 'gallery', 'sort_order' => 11, 'content' => ['heading' => 'Photo Gallery', 'items' => [['title' => 'Shot 1', 'description' => 'Studio']]]],
            ['section_name' => 'Text Block', 'section_type' => 'text', 'sort_order' => 12, 'content' => ['heading' => 'Editorial Essay', 'body' => '<p>Rich copy</p>']],
            ['section_name' => 'Footer Block', 'section_type' => 'footer', 'sort_order' => 13, 'content' => ['copyright_text' => '© 2026 Sections Brand']],
            ['section_name' => 'Hidden Secret', 'section_type' => 'text', 'sort_order' => 14, 'status' => 0, 'content' => ['heading' => 'SHOULD_NOT_BE_VISIBLE']],
        ];

        $this->createSyncedPage($site, [
            'title' => 'Full Sections Page',
            'slug' => 'home',
            'is_homepage' => true,
        ], $sections);

        $html = $this->get('http://sections.test/')->assertOk()->getContent();

        foreach (['header', 'hero', 'about', 'services', 'features', 'testimonials', 'pricing', 'faq', 'cta', 'contact', 'gallery', 'text', 'footer'] as $type) {
            $this->assertStringContainsString("data-section-type=\"{$type}\"", $html);
        }

        $this->assertStringNotContainsString('SHOULD_NOT_BE_VISIBLE', $html);
        $this->assertLessThan(strpos($html, 'About Our Craft'), strpos($html, 'Hero First Heading'));
        $this->assertLessThan(strpos($html, 'Join Today'), strpos($html, 'Common Questions'));
    }

    // -------------------------------------------------------------------------
    // 3. Publishing, Status & Verification Enforcement
    // -------------------------------------------------------------------------

    public function test_draft_unpublished_and_soft_deleted_pages_return_404_while_admin_preview_remains_authorized(): void
    {
        $modern = Theme::where('slug', 'modern')->firstOrFail();
        $site = $this->createPublicWebsite('publishing.test', $modern);

        $draftPage = $this->createSyncedPage($site, [
            'title' => 'Secret Draft',
            'slug' => 'secret-draft',
            'status' => 0,
        ]);

        $draftHome = $this->createSyncedPage($site, [
            'title' => 'Draft Homepage',
            'slug' => 'home',
            'is_homepage' => true,
            'status' => 0,
        ]);

        $deletedPage = $this->createSyncedPage($site, [
            'title' => 'Deleted Page',
            'slug' => 'removed-page',
            'status' => 1,
        ]);
        $deletedPage->delete();

        $this->get('http://publishing.test/')->assertNotFound()->assertDontSee('Draft Homepage');
        $this->get('http://publishing.test/secret-draft')->assertNotFound()->assertDontSee('Secret Draft');
        $this->get('http://publishing.test/removed-page')->assertNotFound()->assertDontSee('Deleted Page');

        // Published page can be previewed by authorized admin
        $livePage = $this->createSyncedPage($site, [
            'title' => 'Live Admin Preview',
            'slug' => 'live-preview',
            'status' => 1,
        ]);

        $this->get('http://localhost'.route('websites.pages.preview', [$site, $livePage], false))->assertRedirect('http://localhost/login');
        $this->actingAs($this->admin)
            ->get('http://localhost'.route('websites.pages.preview', [$site, $livePage], false))
            ->assertOk()
            ->assertSee('Live Admin Preview');

        // Draft page remains inaccessible even on admin preview if unpublished
        $this->actingAs($this->admin)
            ->get('http://localhost'.route('websites.pages.preview', [$site, $draftPage], false))
            ->assertNotFound();

        $this->assertSame(0, $draftHome->status);
    }

    public function test_inactive_website_inactive_domain_and_unverified_domain_policy_are_enforced(): void
    {
        $modern = Theme::where('slug', 'modern')->firstOrFail();

        $inactiveSite = $this->createPublicWebsite('inactive-site.test', $modern, websiteStatus: 0, domainStatus: 1, verified: true);
        $this->createSyncedPage($inactiveSite, ['title' => 'Hidden Site Home', 'slug' => 'home', 'is_homepage' => true]);

        $inactiveDomainSite = $this->createPublicWebsite('inactive-domain.test', $modern, websiteStatus: 1, domainStatus: 0, verified: true);
        $this->createSyncedPage($inactiveDomainSite, ['title' => 'Hidden Domain Home', 'slug' => 'home', 'is_homepage' => true]);

        $unverifiedSite = $this->createPublicWebsite('unverified-domain.test', $modern, websiteStatus: 1, domainStatus: 1, verified: false);
        $this->createSyncedPage($unverifiedSite, ['title' => 'Unverified Home', 'slug' => 'home', 'is_homepage' => true]);

        $this->get('http://inactive-site.test/')->assertNotFound()->assertDontSee('Hidden Site Home');
        $this->get('http://inactive-domain.test/')->assertNotFound()->assertDontSee('Hidden Domain Home');

        // By default require_verified_domain is false (matches existing policy)
        config(['tenancy.require_verified_domain' => false]);
        $this->get('http://unverified-domain.test/')->assertOk()->assertSee('Unverified Home');

        // When verification policy is strictly enabled, unverified domains are blocked
        config(['tenancy.require_verified_domain' => true]);
        $this->get('http://unverified-domain.test/')->assertNotFound()->assertDontSee('Unverified Home');
    }

    // -------------------------------------------------------------------------
    // 4. Theme, Customization, SEO & Media
    // -------------------------------------------------------------------------

    public function test_all_four_themes_customization_seo_metadata_and_media_urls_render_correctly(): void
    {
        Storage::fake('public');

        foreach (['gothic', 'modern', 'elegant', 'minimal'] as $slug) {
            $theme = Theme::where('slug', $slug)->firstOrFail();
            $domain = "{$slug}-public.test";
            $site = $this->createPublicWebsite($domain, $theme);

            $logo = UploadedFile::fake()->image("{$slug}-logo.png", 180, 60);
            $favicon = UploadedFile::fake()->image("{$slug}-fav.png", 32, 32);
            $ogImage = UploadedFile::fake()->image("{$slug}-og.jpg", 1200, 630);
            $ogPath = 'storage/'.$ogImage->store("websites/{$site->id}/media", 'public');

            $this->actingAs($this->admin)->post('http://localhost'.route('websites.theme.settings.update', $site, false), [
                'theme_id' => $theme->id,
                'primary_color' => '#db2777',
                'secondary_color' => '#1e1b4b',
                'logo_file' => $logo,
                'favicon_file' => $favicon,
                'custom_css' => ".marker-{$slug} { border-width: 2px; }",
            ])->assertRedirect();

            $page = $this->createSyncedPage($site, [
                'title' => ucfirst($slug).' Home',
                'slug' => 'home',
                'is_homepage' => true,
                'meta_title' => ucfirst($slug).' Custom SEO Title',
                'meta_description' => 'SEO description for '.$slug,
                'canonical_url' => "https://{$domain}/",
                'og_image' => $ogPath,
            ]);

            Metadata::create([
                'website_id' => $site->id,
                'page_id' => $page->id,
                'meta_title' => ucfirst($slug).' Custom SEO Title',
                'meta_description' => 'SEO description for '.$slug,
                'canonical_url' => "https://{$domain}/",
                'robots' => 'index, follow',
                'og_image' => $ogPath,
            ]);
            app(PageSyncService::class)->syncPageToTenant($page->fresh(), $site);

            $html = $this->get("http://{$domain}/")->assertOk()->getContent();

            $this->assertStringContainsString("data-theme=\"{$slug}\"", $html);
            $this->assertStringContainsString("css/themes/{$slug}.css", $html);
            $this->assertStringContainsString('--cbh-theme-primary: #db2777;', $html);
            $this->assertStringContainsString(".marker-{$slug}", $html);
            $this->assertStringContainsString("<title>{$slug} Custom SEO Title</title>", str_ireplace(ucfirst($slug), $slug, $html));
            $this->assertStringContainsString('meta name="description" content="SEO description for '.$slug.'"', $html);
            $this->assertStringContainsString('property="og:title"', $html);
            $this->assertStringContainsString('property="og:image"', $html);
            $this->assertStringContainsString('rel="icon"', $html);
            $this->assertStringContainsString("/storage/websites/{$site->id}/media/", $html);
            $this->assertStringNotContainsString(storage_path(), $html);
        }
    }

    // -------------------------------------------------------------------------
    // 5. Isolation, Cache Invalidation & Error Handling
    // -------------------------------------------------------------------------

    public function test_cache_isolation_and_invalidation_on_page_publish_unpublish_and_domain_toggle(): void
    {
        $modern = Theme::where('slug', 'modern')->firstOrFail();
        $siteA = $this->createPublicWebsite('cache-a.test', $modern);
        $siteB = $this->createPublicWebsite('cache-b.test', $modern);

        $pageA = $this->createSyncedPage($siteA, [
            'title' => 'Cached Alpha V1',
            'slug' => 'home',
            'is_homepage' => true,
            'status' => 1,
        ]);

        $this->createSyncedPage($siteB, [
            'title' => 'Cached Beta V1',
            'slug' => 'home',
            'is_homepage' => true,
            'status' => 1,
        ]);

        // Warm caches for both websites
        $this->get('http://cache-a.test/')->assertOk()->assertSee('Cached Alpha V1')->assertDontSee('Cached Beta V1');
        $this->get('http://cache-b.test/')->assertOk()->assertSee('Cached Beta V1')->assertDontSee('Cached Alpha V1');

        // Edit and republish Page A -> cache invalidated immediately
        $pageA->update(['title' => 'Cached Alpha V2']);
        $this->get('http://cache-a.test/')->assertOk()->assertSee('Cached Alpha V2');
        $this->get('http://cache-b.test/')->assertOk()->assertSee('Cached Beta V1');

        // Unpublish Page A -> immediately returns 404
        $pageA->update(['status' => 0]);
        $this->get('http://cache-a.test/')->assertNotFound();

        // Republish Page A -> immediately accessible again
        $pageA->update(['status' => 1]);
        $this->get('http://cache-a.test/')->assertOk()->assertSee('Cached Alpha V2');

        // Disable domain -> domain cache invalidates and blocks immediately
        $domainB = Domain::where('domain', 'cache-b.test')->firstOrFail();
        $domainB->update(['status' => 0]);
        $this->get('http://cache-b.test/')->assertNotFound();
    }

    public function test_missing_or_unavailable_tenant_database_fails_safely_without_exposing_secrets(): void
    {
        $modern = Theme::where('slug', 'modern')->firstOrFail();

        $noDbSite = $this->createPublicWebsite('no-db-public.test', $modern, withDatabase: false);
        $this->get('http://no-db-public.test/')
            ->assertStatus(503)
            ->assertDontSee('password')
            ->assertDontSee('SQLSTATE');

        $brokenDbSite = $this->createPublicWebsite('broken-db-public.test', $modern, withDatabase: false);
        WebsiteDatabaseConnection::create([
            'website_id' => $brokenDbSite->id,
            'driver' => 'sqlite',
            'host' => '127.0.0.1',
            'port' => 3306,
            'database' => storage_path('framework/testing/nonexistent_dir_xyz/missing.sqlite'),
            'username' => 'secret_db_user',
            'password' => 'super_secret_db_password',
        ]);

        $brokenResp = $this->get('http://broken-db-public.test/');
        $brokenResp->assertStatus(503);
        $brokenResp->assertDontSee('super_secret_db_password');
        $brokenResp->assertDontSee('secret_db_user');
        $brokenResp->assertDontSee('SQLSTATE');
        $brokenResp->assertDontSee('nonexistent_dir_xyz');

        $this->assertSame('sqlite', DB::getDefaultConnection());
        $this->assertNotNull($noDbSite->id);
    }
}
