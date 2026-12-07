<?php

namespace Tests\Feature;

use App\Http\Middleware\TenantConnection;
use App\Models\Customer;
use App\Models\Domain;
use App\Models\Page;
use App\Models\PageSection;
use App\Models\Template;
use App\Models\Theme;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteDatabaseConnection;
use App\Models\WebsiteThemeSetting;
use App\Services\PageResolutionService;
use Database\Seeders\TemplateSeeder;
use Database\Seeders\ThemeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PageManagementFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Customer $customer;

    /** @var list<string> */
    protected array $tempSqlitePaths = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->customer = Customer::factory()->create();
    }

    protected function tearDown(): void
    {
        DB::purge('tenant');

        foreach ($this->tempSqlitePaths as $path) {
            if (File::exists($path)) {
                File::delete($path);
            }
        }

        parent::tearDown();
    }

    /**
     * Create an isolated tenant SQLite database wired to a Website for domain & identical-slug tests.
     *
     * @param  list<array{section_name: string, section_type: string, content: array<string, mixed>, sort_order: int}>  $sections
     */
    protected function createTenantWebsiteWithSlugPage(
        string $domainName,
        ?Template $websiteTemplate,
        ?Template $pageTemplate,
        ?Theme $theme,
        string $slug,
        string $title,
        string $bodyContent,
        array $sections = []
    ): Website {
        $testDir = storage_path('framework/testing');
        if (! File::exists($testDir)) {
            File::makeDirectory($testDir, 0755, true);
        }

        $sqlitePath = "{$testDir}/page_iso_".md5($domainName.microtime(true)).'.sqlite';
        touch($sqlitePath);
        $this->tempSqlitePaths[] = $sqlitePath;

        $website = Website::factory()->create([
            'customer_id' => $this->customer->id,
            'template_id' => $websiteTemplate?->id,
            'website_name' => 'Brand '.strtoupper(substr(md5($domainName), 0, 5)),
            'domain' => $domainName,
            'status' => 1,
            'provisioning_status' => 'provisioned',
        ]);

        Domain::create([
            'tenant_id' => $website->id,
            'domain' => $domainName,
            'is_primary' => true,
            'status' => 1,
        ]);

        WebsiteDatabaseConnection::create([
            'website_id' => $website->id,
            'driver' => 'sqlite',
            'host' => '127.0.0.1',
            'port' => 3306,
            'database' => $sqlitePath,
            'username' => 'root',
            'password' => '',
        ]);

        if ($theme) {
            WebsiteThemeSetting::create([
                'website_id' => $website->id,
                'theme_id' => $theme->id,
                'setting_key' => 'active_theme',
                'setting_value' => 'active',
            ]);
        }

        // Also seed corresponding central Page for navigation / admin parity
        $centralPage = Page::factory()->create([
            'website_id' => $website->id,
            'template_id' => $pageTemplate?->id ?? $websiteTemplate?->id,
            'title' => $title,
            'slug' => $slug,
            'page_type' => 'standard',
            'status' => 1,
            'content' => $bodyContent,
        ]);

        TenantConnection::configureRaw('sqlite', '127.0.0.1', 3306, $sqlitePath, 'root', '');

        Schema::connection('tenant')->create('pages', function ($table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('website_id')->nullable();
            $table->unsignedBigInteger('central_page_id')->nullable();
            $table->unsignedBigInteger('template_id')->nullable();
            $table->string('template_slug')->nullable();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('page_type')->default('standard');
            $table->boolean('is_homepage')->default(false);
            $table->tinyInteger('status')->default(1);
            $table->longText('content')->nullable();
            $table->timestamps();
        });

        Schema::connection('tenant')->create('page_sections', function ($table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('page_id');
            $table->string('section_name');
            $table->string('section_type');
            $table->longText('content')->nullable();
            $table->integer('sort_order')->default(0);
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });

        $tenantPageId = DB::connection('tenant')->table('pages')->insertGetId([
            'website_id' => $website->id,
            'central_page_id' => $centralPage->id,
            'template_id' => $pageTemplate?->id,
            'template_slug' => $pageTemplate?->slug,
            'title' => $title,
            'slug' => $slug,
            'page_type' => 'standard',
            'is_homepage' => 0,
            'status' => 1,
            'content' => $bodyContent,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($sections as $section) {
            DB::connection('tenant')->table('page_sections')->insert([
                'page_id' => $tenantPageId,
                'section_name' => $section['section_name'],
                'section_type' => $section['section_type'],
                'content' => json_encode($section['content']),
                'sort_order' => $section['sort_order'],
                'status' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::purge('tenant');

        return $website;
    }

    // ------------------------------------------------------------------
    // Template Assignment (Items 1 - 10)
    // ------------------------------------------------------------------

    public function test_1_to_4_page_create_form_displays_default_template_and_persists_selection(): void
    {
        $this->seed(TemplateSeeder::class);

        $business = Template::where('slug', 'business-blueprint')->firstOrFail();
        $portfolio = Template::where('slug', 'portfolio-blueprint')->firstOrFail();

        $website = Website::factory()->create([
            'customer_id' => $this->customer->id,
            'template_id' => $business->id,
        ]);

        // Form displays template options and selects website template by default
        $formResponse = $this->actingAs($this->user)->get(route('websites.pages.create', $website));
        $formResponse->assertStatus(200);
        $formResponse->assertSee('name="template_id"', false);
        $formResponse->assertSee($business->template_name);
        $formResponse->assertSee($portfolio->template_name);
        $formResponse->assertSee('value="'.$business->id.'" selected', false);

        // Selecting a different template persists page-level template_id and initializes blueprint sections
        $storeResponse = $this->actingAs($this->user)->post(route('websites.pages.store', $website), [
            'title' => 'Showcase Work',
            'slug' => 'showcase-work',
            'page_type' => 'landing',
            'template_id' => $portfolio->id,
            'initialize_from_template' => '1',
            'content' => 'Custom showcase content.',
            'status' => 1,
        ]);

        $page = Page::where('website_id', $website->id)->where('slug', 'showcase-work')->firstOrFail();
        $storeResponse->assertRedirect(route('websites.pages.show', [$website, $page]));
        $this->assertSame($portfolio->id, $page->template_id);
        $this->assertGreaterThan(0, $page->sections()->count());

        // Creating a page without supplying template_id falls back cleanly to website's template_id
        $this->actingAs($this->user)->post(route('websites.pages.store', $website), [
            'title' => 'Inherited Template Page',
            'slug' => 'inherited-template-page',
            'page_type' => 'standard',
            'status' => 1,
        ])->assertRedirect();

        $inheritedPage = Page::where('website_id', $website->id)->where('slug', 'inherited-template-page')->firstOrFail();
        $this->assertSame($business->id, $inheritedPage->template_id);
    }

    public function test_5_to_7_page_edit_displays_actual_assigned_template_and_preserves_content_and_sections(): void
    {
        $this->seed(TemplateSeeder::class);

        $business = Template::where('slug', 'business-blueprint')->firstOrFail();
        $portfolio = Template::where('slug', 'portfolio-blueprint')->firstOrFail();
        $agency = Template::where('slug', 'agency-blueprint')->firstOrFail();

        $website = Website::factory()->create([
            'customer_id' => $this->customer->id,
            'template_id' => $business->id,
        ]);

        // Page uses Portfolio (different from Website's Business default)
        $page = Page::factory()->create([
            'website_id' => $website->id,
            'template_id' => $portfolio->id,
            'title' => 'Our Craft',
            'slug' => 'our-craft',
            'content' => 'Irreplaceable narrative copy.',
        ]);

        $section = PageSection::factory()->create([
            'page_id' => $page->id,
            'section_name' => 'Custom Intro',
            'section_type' => 'hero',
            'content' => ['heading' => 'Keep This Heading'],
        ]);

        // Edit form must select Portfolio (page's actual template), NOT Business (website default)
        $editResponse = $this->actingAs($this->user)->get(route('websites.pages.edit', [$website, $page]));
        $editResponse->assertStatus(200);
        $this->assertMatchesRegularExpression(
            '/<select[^>]*id="template_id"[^>]*>(?:(?!<\/select>).)*?<option value="'.$portfolio->id.'" selected>/s',
            $editResponse->getContent()
        );
        $this->assertDoesNotMatchRegularExpression(
            '/<select[^>]*id="template_id"[^>]*>(?:(?!<\/select>).)*?<option value="'.$business->id.'" selected>/s',
            $editResponse->getContent()
        );

        // Changing page template to Agency preserves page content and existing sections
        $this->actingAs($this->user)->put(route('websites.pages.update', [$website, $page]), [
            'title' => 'Our Craft Updated',
            'slug' => 'our-craft',
            'page_type' => 'standard',
            'template_id' => $agency->id,
            'content' => 'Irreplaceable narrative copy.',
            'status' => 1,
        ])->assertRedirect(route('websites.pages.show', [$website, $page]));

        $page->refresh();
        $this->assertSame($agency->id, $page->template_id);
        $this->assertSame('Irreplaceable narrative copy.', $page->content);
        $this->assertSame(1, $page->sections()->count());
        $this->assertSame('Keep This Heading', $page->sections()->first()->content['heading']);
        $this->assertSame($section->id, $page->sections()->first()->id);
    }

    public function test_8_to_10_validation_rejects_invalid_or_unpermitted_templates_and_preserves_omitted_field(): void
    {
        $websiteA = Website::factory()->create(['customer_id' => $this->customer->id]);
        $websiteB = Website::factory()->create(['customer_id' => $this->customer->id]);

        // Draft/inactive template specifically assigned only to Website B (not active for Website A)
        $websiteBOnlyTemplate = Template::factory()->create([
            'template_name' => 'Beta Private Draft',
            'status' => 0,
        ]);
        $websiteB->update(['template_id' => $websiteBOnlyTemplate->id]);

        $activeTemplate = Template::factory()->create(['status' => 1]);

        // Non-existent template ID is rejected cleanly
        $invalidResp = $this->actingAs($this->user)
            ->from(route('websites.pages.create', $websiteA))
            ->post(route('websites.pages.store', $websiteA), [
                'title' => 'Bad Template',
                'slug' => 'bad-template',
                'page_type' => 'standard',
                'template_id' => 999999,
            ]);
        $invalidResp->assertRedirect(route('websites.pages.create', $websiteA));
        $invalidResp->assertSessionHasErrors('template_id');

        // Unpermitted / inactive template belonging to unrelated website is rejected on Website A
        $unrelatedResp = $this->actingAs($this->user)
            ->from(route('websites.pages.create', $websiteA))
            ->post(route('websites.pages.store', $websiteA), [
                'title' => 'Unpermitted Template Page',
                'slug' => 'unpermitted-template-page',
                'page_type' => 'standard',
                'template_id' => $websiteBOnlyTemplate->id,
            ]);
        $unrelatedResp->assertRedirect(route('websites.pages.create', $websiteA));
        $unrelatedResp->assertSessionHasErrors('template_id');

        // Partial update omitting template_id preserves existing assignment
        $page = Page::factory()->create([
            'website_id' => $websiteA->id,
            'template_id' => $activeTemplate->id,
            'title' => 'Partial Update Page',
            'slug' => 'partial-update-page',
        ]);

        $this->actingAs($this->user)->put(route('websites.pages.update', [$websiteA, $page]), [
            'title' => 'Partial Update Renamed',
            'slug' => 'partial-update-page',
            'page_type' => 'standard',
            'status' => 1,
        ])->assertRedirect(route('websites.pages.show', [$websiteA, $page]));

        $page->refresh();
        $this->assertSame($activeTemplate->id, $page->template_id);
        $this->assertSame('Partial Update Renamed', $page->title);

        // Also validate old selection stays preserved on validation failure in Edit form
        $failEdit = $this->actingAs($this->user)
            ->from(route('websites.pages.edit', [$websiteA, $page]))
            ->put(route('websites.pages.update', [$websiteA, $page]), [
                'title' => '',
                'slug' => 'partial-update-page',
                'page_type' => 'standard',
                'template_id' => $activeTemplate->id,
            ]);
        $failEdit->assertRedirect(route('websites.pages.edit', [$websiteA, $page]));
        $failEdit->assertSessionHasErrors('title');
    }

    // ------------------------------------------------------------------
    // Website-Level Preview Isolation (Items 11 - 14)
    // ------------------------------------------------------------------

    public function test_11_to_14_global_and_website_previews_enforce_website_scoping_and_authorization(): void
    {
        $this->seed(TemplateSeeder::class);
        $business = Template::where('slug', 'business-blueprint')->firstOrFail();

        $siteA = Website::factory()->create([
            'customer_id' => $this->customer->id,
            'website_name' => 'Alpha Corp',
            'domain' => 'alpha-preview.test',
        ]);
        $siteB = Website::factory()->create([
            'customer_id' => $this->customer->id,
            'website_name' => 'Beta Corp',
            'domain' => 'beta-preview.test',
        ]);

        $pageA = Page::factory()->create([
            'website_id' => $siteA->id,
            'template_id' => $business->id,
            'title' => 'Alpha About',
            'slug' => 'about',
            'status' => 1,
            'content' => 'Exclusive Alpha Company Story',
        ]);

        $pageB = Page::factory()->create([
            'website_id' => $siteB->id,
            'template_id' => $business->id,
            'title' => 'Beta About',
            'slug' => 'about',
            'status' => 1,
            'content' => 'Exclusive Beta Company Story',
        ]);

        // Global preview scoped with pageB ID + siteB ID returns Beta's page cleanly
        $okPreview = $this->actingAs($this->user)->get(route('pages.preview', [
            'slug' => $pageB->id,
            'website_id' => $siteB->id,
        ]));
        $okPreview->assertStatus(200);
        $okPreview->assertSee('Beta About');
        $okPreview->assertSee('Exclusive Beta Company Story');
        $okPreview->assertDontSee('Exclusive Alpha Company Story');

        // Cross-website global preview: Page B ID under Site A website_id MUST return 404
        $this->actingAs($this->user)->get(route('pages.preview', [
            'slug' => $pageB->id,
            'website_id' => $siteA->id,
        ]))->assertStatus(404);

        // Global preview by ambiguous slug 'about' without website_id MUST return 404 (never guess!)
        $this->actingAs($this->user)->get(route('pages.preview', 'about'))
            ->assertStatus(404);

        // Numeric page ID without website_id MUST return 404
        $this->actingAs($this->user)->get(route('pages.preview', $pageA->id))
            ->assertStatus(404);

        // Non-existent website_id returns 404
        $this->actingAs($this->user)->get(route('pages.preview', [
            'slug' => $pageA->id,
            'website_id' => 999999,
        ]))->assertStatus(404);

        // Website-scoped dedicated preview route blocks cross-website access cleanly
        $this->actingAs($this->user)->get(route('websites.pages.preview', [$siteA, $pageB]))
            ->assertStatus(404);

        $this->actingAs($this->user)->get(route('websites.pages.preview', [$siteB, $pageB]))
            ->assertStatus(200)
            ->assertSee('Exclusive Beta Company Story');

        // Guest access is redirected cleanly to login
        auth()->logout();
        $this->get(route('pages.preview', ['slug' => $pageB->id, 'website_id' => $siteB->id]))
            ->assertRedirect(route('login'));

        // Policy denial blocks unauthorized users cleanly
        $denyPolicy = new class
        {
            public function view(User $user, Website $website): bool
            {
                return false;
            }
        };
        Gate::policy(Website::class, $denyPolicy::class);
        $this->actingAs($this->user)->get(route('pages.preview', [
            'slug' => $pageB->id,
            'website_id' => $siteB->id,
        ]))->assertStatus(403);
    }

    // ------------------------------------------------------------------
    // Identical Slug Handling & Cache Isolation (Items 15 - 20)
    // ------------------------------------------------------------------

    public function test_15_to_20_identical_about_slug_across_two_websites_renders_strictly_isolated_content_template_sections_and_cache(): void
    {
        $this->seed(ThemeSeeder::class);
        $this->seed(TemplateSeeder::class);

        $gothic = Theme::where('slug', 'gothic')->firstOrFail();
        $modern = Theme::where('slug', 'modern')->firstOrFail();
        $portfolio = Template::where('slug', 'portfolio-blueprint')->firstOrFail();
        $business = Template::where('slug', 'business-blueprint')->firstOrFail();

        $websiteA = $this->createTenantWebsiteWithSlugPage(
            domainName: 'example-a.com',
            websiteTemplate: $business,
            pageTemplate: $portfolio,
            theme: $gothic,
            slug: 'about',
            title: 'About Alpha Studio',
            bodyContent: 'Alpha Studio operates from Obsidian Tower.',
            sections: [
                [
                    'section_name' => 'Alpha Craft',
                    'section_type' => 'hero',
                    'content' => ['heading' => 'Alpha Dark Heritage'],
                    'sort_order' => 1,
                ],
            ]
        );

        $websiteB = $this->createTenantWebsiteWithSlugPage(
            domainName: 'example-b.com',
            websiteTemplate: $portfolio,
            pageTemplate: $business,
            theme: $modern,
            slug: 'about',
            title: 'About Beta Enterprise',
            bodyContent: 'Beta Enterprise delivers clean cloud workflows.',
            sections: [
                [
                    'section_name' => 'Beta Vision',
                    'section_type' => 'hero',
                    'content' => ['heading' => 'Beta Cloud Precision'],
                    'sort_order' => 1,
                ],
            ]
        );

        // Request Website A's /site-page/about
        $respA = $this->get('http://example-a.com/site-page/about');
        $respA->assertStatus(200);
        $respA->assertSee('Alpha Studio operates from Obsidian Tower.');
        $respA->assertSee('Alpha Dark Heritage');
        $respA->assertSee('data-template="templates.portfolio.layout"', false);
        $respA->assertSee('data-theme="gothic"', false);
        $respA->assertDontSee('Beta Enterprise delivers clean cloud workflows.');
        $respA->assertDontSee('Beta Cloud Precision');

        // Request Website B's /site-page/about immediately after -> zero leakage!
        $respB = $this->get('http://example-b.com/site-page/about');
        $respB->assertStatus(200);
        $respB->assertSee('Beta Enterprise delivers clean cloud workflows.');
        $respB->assertSee('Beta Cloud Precision');
        $respB->assertSee('data-template="templates.business.layout"', false);
        $respB->assertSee('data-theme="modern"', false);
        $respB->assertDontSee('Alpha Studio operates from Obsidian Tower.');
        $respB->assertDontSee('Alpha Dark Heritage');

        // Verify navigation cache keys include website ID and prevent cross-website cache leakage
        $resolutionService = app(PageResolutionService::class);
        $keyA = $resolutionService->navigationCacheKey($websiteA->id);
        $keyB = $resolutionService->navigationCacheKey($websiteB->id);
        $this->assertNotSame($keyA, $keyB);
        $this->assertStringContainsString((string) $websiteA->id, $keyA);
        $this->assertStringContainsString((string) $websiteB->id, $keyB);
        $this->assertTrue(Cache::has($keyA));
        $this->assertTrue(Cache::has($keyB));

        // Central Pages Directory links scope preview queries with website_id cleanly
        $directoryResp = $this->actingAs($this->user)->get('http://localhost'.route('pages.index', [], false));
        $directoryResp->assertStatus(200);
        $directoryResp->assertSee('website_id='.$websiteA->id, false);
        $directoryResp->assertSee('website_id='.$websiteB->id, false);
    }

    public function test_21_to_23_same_website_slug_uniqueness_and_draft_restrictions_are_enforced(): void
    {
        $website = Website::factory()->create(['customer_id' => $this->customer->id]);

        Page::factory()->create([
            'website_id' => $website->id,
            'slug' => 'about',
            'status' => 0, // Draft
        ]);

        // Duplicate slug within the SAME website is still rejected
        $duplicate = $this->actingAs($this->user)
            ->from(route('websites.pages.create', $website))
            ->post(route('websites.pages.store', $website), [
                'title' => 'Duplicate About',
                'slug' => 'about',
                'page_type' => 'standard',
                'status' => 1,
            ]);
        $duplicate->assertRedirect(route('websites.pages.create', $website));
        $duplicate->assertSessionHasErrors('slug');

        // Draft pages remain blocked from public/global preview
        $draftPage = Page::where('website_id', $website->id)->where('slug', 'about')->firstOrFail();
        $this->actingAs($this->user)->get(route('pages.preview', [
            'slug' => $draftPage->id,
            'website_id' => $website->id,
        ]))->assertStatus(404);
    }
}
