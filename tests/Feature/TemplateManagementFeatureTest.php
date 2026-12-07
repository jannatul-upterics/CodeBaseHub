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
use App\Services\SectionRegistry;
use App\Services\TemplateBlueprintService;
use Database\Seeders\ThemeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TemplateManagementFeatureTest extends TestCase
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
     * Create an isolated tenant SQLite database attached to a Website for public/tenant rendering checks.
     *
     * @param  list<array{section_name: string, section_type: string, content: array<string, mixed>, sort_order: int}>  $sections
     */
    protected function createTenantWebsiteWithPage(
        string $domainName,
        ?Template $template = null,
        ?Theme $theme = null,
        string $pageSlug = 'home',
        array $sections = []
    ): Website {
        $testDir = storage_path('framework/testing');
        if (! File::exists($testDir)) {
            File::makeDirectory($testDir, 0755, true);
        }

        $sqlitePath = "{$testDir}/tpl_test_".md5($domainName.microtime(true)).'.sqlite';
        touch($sqlitePath);
        $this->tempSqlitePaths[] = $sqlitePath;

        TenantConnection::configureRaw('sqlite', '127.0.0.1', 3306, $sqlitePath, 'root', '');

        Schema::connection('tenant')->create('pages', function ($table): void {
            $table->bigIncrements('id');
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
            'template_id' => $template?->id,
            'template_slug' => $template?->slug,
            'title' => 'Tenant Home '.$domainName,
            'slug' => $pageSlug,
            'page_type' => 'landing',
            'is_homepage' => 1,
            'status' => 1,
            'content' => 'Isolated page content for '.$domainName,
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

        $website = Website::factory()->create([
            'customer_id' => $this->customer->id,
            'template_id' => $template?->id,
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

        return $website;
    }

    public function test_1_and_2_template_creation_and_editing_with_new_fields(): void
    {
        Storage::fake('public');

        $response = $this->actingAs($this->user)->post(route('templates.store'), [
            'template_name' => 'Corporate Business Architecture',
            'slug' => 'corporate-business-architecture',
            'category' => 'business',
            'view_path' => 'templates.business.layout',
            'description' => 'Structured enterprise website blueprint.',
            'version' => '1.0.0',
            'status' => 1,
        ]);

        $response->assertRedirect(route('templates.index'));

        $template = Template::where('slug', 'corporate-business-architecture')->firstOrFail();
        $this->assertSame('business', $template->category);
        $this->assertSame('templates.business.layout', $template->view_path);
        $this->assertIsArray($template->section_blueprint);

        $updateResponse = $this->actingAs($this->user)->put(route('templates.update', $template), [
            'template_name' => 'Updated Business Architecture',
            'slug' => 'corporate-business-architecture',
            'category' => 'agency',
            'view_path' => 'templates.agency.layout',
            'description' => 'Updated agency narrative description.',
            'version' => '2.0.0',
            'status' => 1,
        ]);

        $updateResponse->assertRedirect(route('templates.show', $template));

        $template->refresh();
        $this->assertSame('Updated Business Architecture', $template->template_name);
        $this->assertSame('templates.agency.layout', $template->view_path);
        $this->assertSame('agency', $template->category);
    }

    public function test_3_and_4_view_path_validation_rejects_invalid_traversal_and_missing_views(): void
    {
        // Traversal or non-template paths must fail validation
        $traversal = $this->actingAs($this->user)
            ->from(route('templates.create'))
            ->post(route('templates.store'), [
                'template_name' => 'Traversal Attempt',
                'slug' => 'traversal-attempt',
                'view_path' => '../../.env',
                'status' => 1,
            ]);
        $traversal->assertRedirect(route('templates.create'));
        $traversal->assertSessionHasErrors('view_path');

        // Outside template directory (even if view exists like layouts.dashboard) must be rejected
        $outsideView = $this->actingAs($this->user)
            ->from(route('templates.create'))
            ->post(route('templates.store'), [
                'template_name' => 'Outside Layout',
                'slug' => 'outside-layout',
                'view_path' => 'layouts.dashboard',
                'status' => 1,
            ]);
        $outsideView->assertRedirect(route('templates.create'));
        $outsideView->assertSessionHasErrors('view_path');

        // Missing view inside templates namespace must be rejected
        $missingView = $this->actingAs($this->user)
            ->from(route('templates.create'))
            ->post(route('templates.store'), [
                'template_name' => 'Missing Blade View',
                'slug' => 'missing-blade-view',
                'view_path' => 'templates.nonexistent.layout',
                'status' => 1,
            ]);
        $missingView->assertRedirect(route('templates.create'));
        $missingView->assertSessionHasErrors('view_path');

        // Preserving existing view_path when unrelated fields are edited without sending view_path
        $template = Template::factory()->create([
            'view_path' => 'templates.portfolio.layout',
        ]);

        $this->actingAs($this->user)->put(route('templates.update', $template), [
            'template_name' => 'Renamed Only',
            'slug' => $template->slug,
            'status' => 1,
        ])->assertRedirect(route('templates.show', $template));

        $template->refresh();
        $this->assertSame('templates.portfolio.layout', $template->view_path);

        // Graceful handling when a stored view_path becomes missing on disk
        $broken = Template::factory()->create([
            'view_path' => 'templates.removed_custom.layout',
        ]);
        $resolvedPath = app(TemplateBlueprintService::class)->resolveViewPath($broken);
        $this->assertTrue(view()->exists($resolvedPath));
    }

    public function test_5_6_and_7_image_path_upload_preservation_replacement_and_removal(): void
    {
        Storage::fake('public');

        $firstFile = UploadedFile::fake()->image('business-preview.png', 1200, 800);

        $this->actingAs($this->user)->post(route('templates.store'), [
            'template_name' => 'Visual Studio',
            'slug' => 'visual-studio',
            'view_path' => 'templates.portfolio.layout',
            'image' => $firstFile,
            'status' => 1,
        ])->assertRedirect(route('templates.index'));

        $template = Template::where('slug', 'visual-studio')->firstOrFail();
        $this->assertNotNull($template->image_path);
        $firstStoredPath = $template->image_path;
        Storage::disk('public')->assertExists($firstStoredPath);
        $this->assertStringContainsString('/storage/', (string) $template->preview_image_url);

        // Step B: Edit without submitting a new file preserves existing image_path
        $this->actingAs($this->user)->put(route('templates.update', $template), [
            'template_name' => 'Visual Studio v2',
            'slug' => 'visual-studio',
            'view_path' => 'templates.portfolio.layout',
            'status' => 1,
        ])->assertRedirect(route('templates.show', $template));

        $template->refresh();
        $this->assertSame($firstStoredPath, $template->image_path);
        Storage::disk('public')->assertExists($firstStoredPath);

        // Step C: Replace image -> new file stored, old file safely deleted when unused elsewhere
        $secondFile = UploadedFile::fake()->image('portfolio-v2.jpg', 1200, 800);
        $this->actingAs($this->user)->put(route('templates.update', $template), [
            'template_name' => 'Visual Studio v2',
            'slug' => 'visual-studio',
            'view_path' => 'templates.portfolio.layout',
            'image' => $secondFile,
            'status' => 1,
        ])->assertRedirect(route('templates.show', $template));

        $template->refresh();
        $secondStoredPath = $template->image_path;
        $this->assertNotSame($firstStoredPath, $secondStoredPath);
        Storage::disk('public')->assertMissing($firstStoredPath);
        Storage::disk('public')->assertExists($secondStoredPath);

        // Ensure replacing/removing does NOT delete a shared path referenced by another template
        $sharedConsumer = Template::factory()->create([
            'image_path' => $secondStoredPath,
        ]);

        // Step D: Remove image on $template via remove_image=1 -> clears $template->image_path, preserves shared file!
        $this->actingAs($this->user)->put(route('templates.update', $template), [
            'template_name' => 'Visual Studio v2',
            'slug' => 'visual-studio',
            'view_path' => 'templates.portfolio.layout',
            'remove_image' => '1',
            'status' => 1,
        ])->assertRedirect(route('templates.show', $template));

        $template->refresh();
        $this->assertNull($template->image_path);
        Storage::disk('public')->assertExists($secondStoredPath);

        // Clean up shared reference then remove
        $sharedConsumer->delete();
    }

    public function test_8_and_9_blueprint_creation_validation_and_customization_preserves_existing_pages(): void
    {
        $invalidBlueprint = [
            'sections' => [
                [
                    'section_name' => 'Bad Block',
                    'section_type' => 'unregistered_alien_type',
                    'sort_order' => 1,
                ],
            ],
        ];

        $badResp = $this->actingAs($this->user)
            ->from(route('templates.create'))
            ->post(route('templates.store'), [
                'template_name' => 'Invalid Blueprint Template',
                'slug' => 'invalid-blueprint-template',
                'view_path' => 'templates.business.layout',
                'blueprint_json' => json_encode($invalidBlueprint),
                'status' => 1,
            ]);
        $badResp->assertRedirect(route('templates.create'));
        $badResp->assertSessionHasErrors('blueprint_json');

        $validBlueprint = [
            'layout_variant' => 'business',
            'sections' => [
                [
                    'section_name' => 'Opening Hero',
                    'section_type' => 'hero',
                    'required' => true,
                    'repeatable' => false,
                    'default_included' => true,
                    'sort_order' => 1,
                    'default_content' => [
                        'heading' => 'Enterprise Platform',
                        'subheading' => 'Modular Growth Engine',
                        'button_text' => 'Book Demo',
                        'button_url' => '#demo',
                    ],
                ],
                [
                    'section_name' => 'Service Capabilities',
                    'section_type' => 'features',
                    'required' => false,
                    'repeatable' => true,
                    'default_included' => true,
                    'sort_order' => 2,
                    'default_content' => [
                        'heading' => 'Our Services',
                        'items' => [
                            ['title' => 'Advisory', 'description' => 'Strategic architecture consulting.'],
                        ],
                    ],
                ],
            ],
        ];

        $this->actingAs($this->user)->post(route('templates.store'), [
            'template_name' => 'Blueprint Business',
            'slug' => 'blueprint-business',
            'view_path' => 'templates.business.layout',
            'blueprint_json' => json_encode($validBlueprint),
            'status' => 1,
        ])->assertRedirect(route('templates.index'));

        $template = Template::where('slug', 'blueprint-business')->firstOrFail();
        $this->assertCount(2, $template->section_blueprint['sections']);

        // Existing page using this template keeps its own content untouched when template blueprint changes
        $website = Website::factory()->create([
            'customer_id' => $this->customer->id,
            'template_id' => $template->id,
        ]);
        $existingPage = Page::factory()->create([
            'website_id' => $website->id,
            'template_id' => $template->id,
            'title' => 'Legacy Services',
            'slug' => 'legacy-services',
            'content' => 'Custom written copy that must never be overwritten.',
        ]);
        PageSection::factory()->create([
            'page_id' => $existingPage->id,
            'section_name' => 'Existing Hero',
            'section_type' => 'hero',
            'content' => ['heading' => 'Existing Custom Heading'],
        ]);

        // Customize template blueprint -> add CTA section
        $updatedBlueprint = $validBlueprint;
        $updatedBlueprint['sections'][] = [
            'section_name' => 'Closing CTA',
            'section_type' => 'cta',
            'required' => false,
            'repeatable' => false,
            'default_included' => true,
            'sort_order' => 3,
            'default_content' => ['heading' => 'Work With Us', 'button_text' => 'Contact Us'],
        ];

        $this->actingAs($this->user)->put(route('templates.update', $template), [
            'template_name' => 'Blueprint Business',
            'slug' => 'blueprint-business',
            'view_path' => 'templates.business.layout',
            'blueprint_json' => json_encode($updatedBlueprint),
            'status' => 1,
        ])->assertRedirect(route('templates.show', $template));

        $existingPage->refresh();
        $this->assertSame('Custom written copy that must never be overwritten.', $existingPage->content);
        $this->assertSame(1, $existingPage->sections()->count());
        $this->assertSame('Existing Custom Heading', $existingPage->sections()->first()->content['heading']);
    }

    public function test_10_template_preview_renders_actual_configured_blade_view_and_blueprint(): void
    {
        $this->seed(ThemeSeeder::class);

        $template = Template::create([
            'template_name' => 'Agency Showcase Live',
            'slug' => 'agency-showcase-live',
            'view_path' => 'templates.agency.layout',
            'description' => 'Live agency narrative template.',
            'version' => '1.0.0',
            'status' => 1,
            'section_blueprint' => [
                'sections' => [
                    [
                        'section_name' => 'Agency Manifesto',
                        'section_type' => 'hero',
                        'default_included' => true,
                        'sort_order' => 1,
                        'default_content' => [
                            'heading' => 'Design Systems That Convert',
                            'subheading' => 'Built directly inside CodeBaseHub templates.',
                        ],
                    ],
                ],
            ],
        ]);

        $previewResp = $this->actingAs($this->user)->get(route('templates.preview', $template));
        $previewResp->assertStatus(200);
        $previewResp->assertSee('data-template="templates.agency.layout"', false);
        $previewResp->assertSee('Design Systems That Convert');

        // Admin show page embeds real preview iframe rather than solely static wireframe text
        $showResp = $this->actingAs($this->user)->get(route('templates.show', $template));
        $showResp->assertStatus(200);
        $showResp->assertSee(route('templates.preview', $template), false);
    }

    public function test_11_12_and_13_template_controller_pages_filters_by_template_and_website_boundaries(): void
    {
        $templateA = Template::factory()->create(['slug' => 'tpl-a']);
        $templateB = Template::factory()->create(['slug' => 'tpl-b']);

        $website1 = Website::factory()->create(['customer_id' => $this->customer->id, 'template_id' => $templateA->id]);
        $website2 = Website::factory()->create(['customer_id' => $this->customer->id, 'template_id' => $templateA->id]);

        $pA1 = Page::factory()->create([
            'website_id' => $website1->id,
            'template_id' => $templateA->id,
            'title' => 'Alpha Template A Page',
            'slug' => 'alpha-a',
        ]);
        $pB1 = Page::factory()->create([
            'website_id' => $website1->id,
            'template_id' => $templateB->id,
            'title' => 'Alpha Template B Page',
            'slug' => 'alpha-b',
        ]);
        $pA2 = Page::factory()->create([
            'website_id' => $website2->id,
            'template_id' => $templateA->id,
            'title' => 'Beta Template A Page',
            'slug' => 'beta-a',
        ]);

        // Filter by Template A + Website 1 -> must ONLY contain $pA1
        $response = $this->actingAs($this->user)->getJson(route('api.templates.pages', [
            'template' => $templateA,
            'website_id' => $website1->id,
        ]));

        $response->assertStatus(200);
        $response->assertJsonPath('success', true);
        $returnedIds = collect($response->json('pages'))->pluck('id')->all();
        $this->assertContains($pA1->id, $returnedIds);
        $this->assertNotContains($pB1->id, $returnedIds);
        $this->assertNotContains($pA2->id, $returnedIds);
        $this->assertNotNull($response->json('pagination.total'));

        // Search filter within template & website
        $searchResp = $this->actingAs($this->user)->getJson(route('api.templates.pages', [
            'template' => $templateA,
            'website_id' => $website1->id,
            'search' => 'NonExistentQuery',
        ]));
        $searchResp->assertStatus(200);
        $this->assertCount(0, $searchResp->json('pages'));

        // Non-existent template ID returns 404
        $this->actingAs($this->user)->getJson('/api/templates/999999/pages')->assertStatus(404);
    }

    public function test_14_and_15_active_website_prevents_template_deletion_while_unused_or_inactive_allows(): void
    {
        $templateActiveSite = Template::factory()->create(['template_name' => 'In-Use Active Template']);
        Website::factory()->create([
            'customer_id' => $this->customer->id,
            'template_id' => $templateActiveSite->id,
            'status' => 1,
        ]);

        $blockedResponse = $this->actingAs($this->user)
            ->from(route('templates.show', $templateActiveSite))
            ->delete(route('templates.destroy', $templateActiveSite));

        $blockedResponse->assertRedirect(route('templates.show', $templateActiveSite));
        $blockedResponse->assertSessionHas('error');
        $this->assertDatabaseHas('templates', ['id' => $templateActiveSite->id]);

        // Template assigned ONLY to an inactive website (status = 0) can be safely deleted
        $templateInactiveOnly = Template::factory()->create(['template_name' => 'Inactive Site Template']);
        $inactiveWebsite = Website::factory()->create([
            'customer_id' => $this->customer->id,
            'template_id' => $templateInactiveOnly->id,
            'status' => 0,
        ]);

        $allowedResponse = $this->actingAs($this->user)->delete(route('templates.destroy', $templateInactiveOnly));
        $allowedResponse->assertRedirect(route('templates.index'));
        $allowedResponse->assertSessionHas('success');
        $this->assertDatabaseMissing('templates', ['id' => $templateInactiveOnly->id]);

        // Foreign key nullOnDelete sets website's template_id to null cleanly
        $inactiveWebsite->refresh();
        $this->assertNull($inactiveWebsite->template_id);
    }

    public function test_16_and_17_page_creation_uses_template_blueprint_and_editing_preserves_content(): void
    {
        $template = Template::create([
            'template_name' => 'SaaS Funnel Blueprint',
            'slug' => 'saas-funnel-blueprint',
            'view_path' => 'templates.saas.layout',
            'status' => 1,
            'section_blueprint' => [
                'sections' => [
                    [
                        'section_name' => 'Product Hero',
                        'section_type' => 'hero',
                        'default_included' => true,
                        'sort_order' => 1,
                        'default_content' => ['heading' => 'Ship Faster With SaaS'],
                    ],
                    [
                        'section_name' => 'Pricing Matrix',
                        'section_type' => 'pricing',
                        'default_included' => true,
                        'sort_order' => 2,
                        'default_content' => ['heading' => 'Transparent Plans'],
                    ],
                ],
            ],
        ]);

        $website = Website::factory()->create([
            'customer_id' => $this->customer->id,
            'template_id' => $template->id,
        ]);

        $this->actingAs($this->user)->post(route('websites.pages.store', $website), [
            'title' => 'Product Overview',
            'slug' => 'product-overview',
            'page_type' => 'landing',
            'template_id' => $template->id,
            'initialize_from_template' => '1',
            'content' => 'Real product overview body.',
            'status' => 1,
        ])->assertRedirect();

        $page = Page::where('website_id', $website->id)->where('slug', 'product-overview')->firstOrFail();
        $this->assertSame($template->id, $page->template_id);
        $this->assertSame(2, $page->sections()->count());
        $this->assertSame('Product Hero', $page->sections()->first()->section_name);

        // Editing page template preserves existing page content and sections
        $otherTemplate = Template::factory()->create([
            'view_path' => 'templates.editorial.layout',
        ]);

        $this->actingAs($this->user)->put(route('websites.pages.update', [$website, $page]), [
            'title' => 'Product Overview Edited',
            'slug' => 'product-overview',
            'page_type' => 'landing',
            'template_id' => $otherTemplate->id,
            'content' => 'Real product overview body.',
            'status' => 1,
        ])->assertRedirect();

        $page->refresh();
        $this->assertSame($otherTemplate->id, $page->template_id);
        $this->assertSame('Real product overview body.', $page->content);
        $this->assertSame(2, $page->sections()->count());
    }

    public function test_18_19_and_20_template_rendering_uses_section_registry_theme_and_isolates_tenants(): void
    {
        $this->seed(ThemeSeeder::class);

        $gothic = Theme::where('slug', 'gothic')->firstOrFail();
        $minimal = Theme::where('slug', 'minimal')->firstOrFail();

        $portfolioTpl = Template::create([
            'template_name' => 'Portfolio Layout',
            'slug' => 'portfolio-layout',
            'view_path' => 'templates.portfolio.layout',
            'status' => 1,
        ]);

        $businessTpl = Template::create([
            'template_name' => 'Business Layout',
            'slug' => 'business-layout',
            'view_path' => 'templates.business.layout',
            'status' => 1,
        ]);

        $siteAlpha = $this->createTenantWebsiteWithPage('portfolio-gothic.test', $portfolioTpl, $gothic, 'home', [
            [
                'section_name' => 'Portfolio Hero',
                'section_type' => 'hero',
                'content' => ['heading' => 'Gothic Portfolio Works'],
                'sort_order' => 1,
            ],
            [
                'section_name' => 'Case Studies',
                'section_type' => 'gallery',
                'content' => [
                    'heading' => 'Selected Commissions',
                    'items' => [['title' => 'Cathedral Hall', 'description' => 'Stone and light study.']],
                ],
                'sort_order' => 2,
            ],
        ]);

        $siteBeta = $this->createTenantWebsiteWithPage('business-minimal.test', $businessTpl, $minimal, 'home', [
            [
                'section_name' => 'Enterprise Hero',
                'section_type' => 'hero',
                'content' => ['heading' => 'Minimal Business Systems'],
                'sort_order' => 1,
            ],
        ]);

        $alphaResp = $this->get('http://portfolio-gothic.test/site-page/home');
        $alphaResp->assertStatus(200);
        $alphaResp->assertSee('data-template="templates.portfolio.layout"', false);
        $alphaResp->assertSee('data-theme="gothic"', false);
        $alphaResp->assertSee('css/themes/gothic.css', false);
        $alphaResp->assertSee('Gothic Portfolio Works');
        $alphaResp->assertSee('Cathedral Hall');
        $alphaResp->assertDontSee('Minimal Business Systems');

        $betaResp = $this->get('http://business-minimal.test/site-page/home');
        $betaResp->assertStatus(200);
        $betaResp->assertSee('data-template="templates.business.layout"', false);
        $betaResp->assertSee('data-theme="minimal"', false);
        $betaResp->assertSee('css/themes/minimal.css', false);
        $betaResp->assertSee('Minimal Business Systems');
        $betaResp->assertDontSee('Gothic Portfolio Works');

        // Confirm central SectionRegistry remains the single section source of truth
        $this->assertArrayHasKey('gallery', app(SectionRegistry::class)->definitions());
        $this->assertNotEquals($siteAlpha->id, $siteBeta->id);
    }
}
