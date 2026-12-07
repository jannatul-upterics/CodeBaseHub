<?php

namespace Tests\Feature;

use App\Http\Middleware\TenantConnection;
use App\Models\Customer;
use App\Models\Page;
use App\Models\PageSection;
use App\Models\Template;
use App\Models\Theme;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteDatabaseConnection;
use App\Models\WebsiteThemeSetting;
use App\Services\PageSyncService;
use App\Services\SectionRegistry;
use Database\Seeders\TemplateSeeder;
use Database\Seeders\ThemeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SectionManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Customer $customer;

    protected Website $website;

    protected Page $page;

    /** @var list<string> */
    protected array $tempSqlitePaths = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->customer = Customer::factory()->create();
        $this->website = Website::factory()->create([
            'customer_id' => $this->customer->id,
            'domain' => 'section-studio.test',
            'status' => 1,
        ]);
        $this->page = Page::factory()->create([
            'website_id' => $this->website->id,
            'title' => 'Section Studio',
            'slug' => 'section-studio',
            'page_type' => 'landing',
            'status' => 1,
        ]);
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

    public function test_1_and_2_all_13_section_types_are_registered_with_dedicated_components(): void
    {
        $registry = app(SectionRegistry::class);
        $definitions = $registry->definitions();

        $expectedTypes = [
            'header', 'hero', 'about', 'services', 'features',
            'testimonials', 'pricing', 'faq', 'cta', 'contact',
            'gallery', 'text', 'footer',
        ];

        foreach ($expectedTypes as $type) {
            $this->assertArrayHasKey($type, $definitions, "Missing section type '{$type}' in SectionRegistry.");
            $viewName = $registry->resolveComponentView($type);
            $this->assertSame("components.sections.{$type}", $viewName);
            $this->assertTrue(view()->exists($viewName), "Missing Blade component view '{$viewName}'.");
        }
    }

    public function test_3_to_6_admin_can_add_edit_duplicate_and_delete_sections(): void
    {
        // Add section
        $addResponse = $this->actingAs($this->user)->post(
            route('websites.pages.sections.store', [$this->website, $this->page]),
            [
                'section_name' => 'Main Hero',
                'section_type' => 'hero',
                'content_format' => 'fields',
                'heading' => 'Build Modular Pages',
                'subheading' => 'Structured architecture',
                'description' => 'Hero descriptive copy.',
                'button_text' => 'Launch',
                'button_url' => '/launch',
                'status' => 1,
            ]
        );
        $addResponse->assertRedirect(route('websites.pages.show', [$this->website, $this->page]));

        $section = $this->page->sections()->where('section_name', 'Main Hero')->firstOrFail();
        $this->assertSame('hero', $section->section_type);
        $this->assertSame('Build Modular Pages', $section->content['heading']);

        // Edit section via structured form
        $this->actingAs($this->user)->put(
            route('websites.pages.sections.update', [$this->website, $this->page, $section]),
            [
                'section_name' => 'Updated Hero',
                'section_type' => 'hero',
                'content_format' => 'fields',
                'heading' => 'Build Faster Websites',
                'subheading' => 'Enterprise Multi-Tenancy',
                'button_text' => 'Start Now',
                'button_url' => 'https://example.com/start',
                'status' => 1,
            ]
        )->assertRedirect(route('websites.pages.show', [$this->website, $this->page]));

        $section->refresh();
        $this->assertSame('Updated Hero', $section->section_name);
        $this->assertSame('Build Faster Websites', $section->content['heading']);

        // Duplicate section
        $this->actingAs($this->user)->post(
            route('websites.pages.sections.duplicate', [$this->website, $this->page, $section])
        )->assertRedirect(route('websites.pages.show', [$this->website, $this->page]));

        $this->assertSame(2, $this->page->sections()->count());
        $duplicate = $this->page->sections()->where('id', '!=', $section->id)->firstOrFail();
        $this->assertSame('Updated Hero (Copy)', $duplicate->section_name);
        $this->assertSame('Build Faster Websites', $duplicate->content['heading']);

        // Restore default content
        $this->actingAs($this->user)->post(
            route('websites.pages.sections.restore_default', [$this->website, $this->page, $duplicate])
        )->assertRedirect(route('websites.pages.show', [$this->website, $this->page]));

        $duplicate->refresh();
        $this->assertNotSame('Build Faster Websites', $duplicate->content['heading'] ?? '');

        // Delete duplicated section
        $this->actingAs($this->user)->delete(
            route('websites.pages.sections.destroy', [$this->website, $this->page, $duplicate])
        )->assertRedirect(route('websites.pages.show', [$this->website, $this->page]));

        $this->assertSame(1, $this->page->sections()->count());
    }

    public function test_7_and_8_section_ordering_and_visibility_control_public_rendering(): void
    {
        $s1 = PageSection::factory()->create([
            'page_id' => $this->page->id,
            'section_name' => 'First Section',
            'section_type' => 'text',
            'sort_order' => 1,
            'status' => 1,
            'content' => ['heading' => 'ALPHA_SECTION_FIRST', 'body' => 'Body one'],
        ]);
        $s2 = PageSection::factory()->create([
            'page_id' => $this->page->id,
            'section_name' => 'Second Section',
            'section_type' => 'cta',
            'sort_order' => 2,
            'status' => 1,
            'content' => ['heading' => 'BETA_SECTION_SECOND', 'button_text' => 'Go'],
        ]);

        // Reorder batch: put $s2 before $s1
        $this->actingAs($this->user)->put(
            route('websites.pages.sections.order', [$this->website, $this->page]),
            ['order' => [$s2->id, $s1->id]]
        )->assertRedirect(route('websites.pages.show', [$this->website, $this->page]));

        $s1->refresh();
        $s2->refresh();
        $this->assertLessThan($s1->sort_order, $s2->sort_order);

        // Toggle $s1 hidden -> hidden from public preview but still editable in admin
        $this->actingAs($this->user)->patch(
            route('websites.pages.sections.toggle', [$this->website, $this->page, $s1])
        )->assertRedirect(route('websites.pages.show', [$this->website, $this->page]));

        $s1->refresh();
        $this->assertSame(0, $s1->status);

        // Admin edit view still lists hidden section
        $this->actingAs($this->user)
            ->get(route('websites.pages.show', [$this->website, $this->page]))
            ->assertStatus(200)
            ->assertSee('First Section')
            ->assertSee('Hidden');

        // Public/preview rendering excludes hidden section and shows visible section cleanly
        $previewResp = $this->actingAs($this->user)
            ->get(route('websites.pages.preview', [$this->website, $this->page]));
        $previewResp->assertStatus(200);
        $previewResp->assertSee('BETA_SECTION_SECOND');
        $previewResp->assertDontSee('ALPHA_SECTION_FIRST');
    }

    public function test_9_to_11_repeaters_navigation_and_contact_fields_save_and_validate_on_server(): void
    {
        Storage::fake('public');

        // Repeater: Pricing plans (add + update + remove items)
        $this->actingAs($this->user)->post(
            route('websites.pages.sections.store', [$this->website, $this->page]),
            [
                'section_name' => 'Plans Grid',
                'section_type' => 'pricing',
                'content_format' => 'fields',
                'heading' => 'Simple Pricing',
                'items' => [
                    [
                        'name' => 'Starter',
                        'price' => '$19',
                        'billing_period' => 'per month',
                        'description' => 'Essential tier',
                        'features_text' => "5 Pages\nSSL Included",
                        'button_text' => 'Choose Starter',
                        'button_url' => '/signup?plan=starter',
                        'highlighted' => '0',
                    ],
                    [
                        'name' => 'Pro',
                        'price' => '$49',
                        'billing_period' => 'per month',
                        'description' => 'Growth tier',
                        'features_text' => "Unlimited Pages\nPriority Support",
                        'button_text' => 'Choose Pro',
                        'button_url' => '/signup?plan=pro',
                        'highlighted' => '1',
                    ],
                ],
                'status' => 1,
            ]
        )->assertRedirect();

        $pricing = $this->page->sections()->where('section_type', 'pricing')->firstOrFail();
        $this->assertCount(2, $pricing->content['items']);
        $this->assertSame('Pro', $pricing->content['items'][1]['name']);
        $this->assertTrue((bool) $pricing->content['items'][1]['highlighted']);

        // Update repeater removing 1st item and updating 2nd
        $this->actingAs($this->user)->put(
            route('websites.pages.sections.update', [$this->website, $this->page, $pricing]),
            [
                'section_name' => 'Plans Grid',
                'section_type' => 'pricing',
                'content_format' => 'fields',
                'heading' => 'Simple Pricing',
                'items' => [
                    [
                        'name' => 'Enterprise',
                        'price' => '$199',
                        'billing_period' => 'per month',
                        'description' => 'Full scale',
                        'features_text' => "Dedicated DB\n24/7 SLA",
                        'button_text' => 'Contact Sales',
                        'button_url' => '/contact',
                        'highlighted' => '1',
                    ],
                ],
                'status' => 1,
            ]
        )->assertRedirect();

        $pricing->refresh();
        $this->assertCount(1, $pricing->content['items']);
        $this->assertSame('Enterprise', $pricing->content['items'][0]['name']);

        // Navigation validation rejects unsafe URLs, accepts internal & external URLs
        $badNav = $this->actingAs($this->user)
            ->from(route('websites.pages.show', [$this->website, $this->page]))
            ->post(route('websites.pages.sections.store', [$this->website, $this->page]), [
                'section_name' => 'Site Header',
                'section_type' => 'header',
                'content_format' => 'fields',
                'site_title' => 'My Brand',
                'nav_links' => [
                    ['label' => 'XSS', 'url' => 'javascript:alert(1)', 'sort_order' => 1, 'visible' => '1'],
                ],
                'status' => 1,
            ]);
        $badNav->assertRedirect(route('websites.pages.show', [$this->website, $this->page]));
        $badNav->assertSessionHasErrors();

        $this->actingAs($this->user)->post(
            route('websites.pages.sections.store', [$this->website, $this->page]),
            [
                'section_name' => 'Site Header',
                'section_type' => 'header',
                'content_format' => 'fields',
                'site_title' => 'My Brand',
                'sticky_header' => '1',
                'button_text' => 'Get Demo',
                'button_url' => '/demo',
                'logo_file' => UploadedFile::fake()->image('brand-logo.png', 240, 80),
                'nav_links' => [
                    ['label' => 'Features', 'url' => '/features', 'sort_order' => 1, 'visible' => '1'],
                    ['label' => 'Docs', 'url' => 'https://docs.example.com', 'sort_order' => 2, 'visible' => '1'],
                    ['label' => 'Hidden Link', 'url' => '/secret', 'sort_order' => 3, 'visible' => '0'],
                ],
                'status' => 1,
            ]
        )->assertRedirect();

        $header = $this->page->sections()->where('section_type', 'header')->firstOrFail();
        $this->assertCount(3, $header->content['nav_links']);
        $this->assertNotEmpty($header->content['logo'] ?? null);

        // Contact validation rejects invalid email and saves valid email/phone/address
        $badContact = $this->actingAs($this->user)
            ->from(route('websites.pages.show', [$this->website, $this->page]))
            ->post(route('websites.pages.sections.store', [$this->website, $this->page]), [
                'section_name' => 'Contact Us',
                'section_type' => 'contact',
                'content_format' => 'fields',
                'heading' => 'Reach Out',
                'email' => 'not-an-email',
                'status' => 1,
            ]);
        $badContact->assertRedirect(route('websites.pages.show', [$this->website, $this->page]));
        $badContact->assertSessionHasErrors('email');

        $this->actingAs($this->user)->post(
            route('websites.pages.sections.store', [$this->website, $this->page]),
            [
                'section_name' => 'Contact Us',
                'section_type' => 'contact',
                'content_format' => 'fields',
                'heading' => 'Reach Out',
                'description' => 'We reply within 1 business day.',
                'email' => 'hello@section-studio.test',
                'phone' => '+1 555-0199',
                'address' => '100 Market Street',
                'show_contact_form' => '1',
                'status' => 1,
            ]
        )->assertRedirect();

        $contact = $this->page->sections()->where('section_type', 'contact')->firstOrFail();
        $this->assertSame('hello@section-studio.test', $contact->content['email']);
        $this->assertTrue((bool) $contact->content['show_contact_form']);
    }

    public function test_12_to_15_json_editor_validation_roundtrip_and_sync_with_structured_forms(): void
    {
        $section = PageSection::factory()->create([
            'page_id' => $this->page->id,
            'section_name' => 'Company About',
            'section_type' => 'about',
            'content' => [
                'heading' => 'Original About Heading',
                'description' => 'Original concise story.',
                'custom_meta_badge' => 'EST-2020',
            ],
        ]);

        // Invalid JSON syntax must be rejected without overwriting existing content
        $invalidSyntax = $this->actingAs($this->user)
            ->from(route('websites.pages.show', [$this->website, $this->page]))
            ->put(route('websites.pages.sections.update', [$this->website, $this->page, $section]), [
                'section_name' => 'Company About',
                'section_type' => 'about',
                'content_format' => 'json',
                'content_json' => '{broken json',
                'status' => 1,
            ]);
        $invalidSyntax->assertSessionHasErrors('content_json');
        $section->refresh();
        $this->assertSame('Original About Heading', $section->content['heading']);

        // Valid JSON updates content while preserving custom fields
        $validJson = json_encode([
            'heading' => 'JSON Updated About',
            'description' => 'Updated through raw JSON editor.',
            'button_text' => 'Read Story',
            'button_url' => '/story',
            'custom_meta_badge' => 'ISO-CERTIFIED',
        ]);

        $this->actingAs($this->user)->put(
            route('websites.pages.sections.update', [$this->website, $this->page, $section]),
            [
                'section_name' => 'Company About',
                'section_type' => 'about',
                'content_format' => 'json',
                'content_json' => $validJson,
                'status' => 1,
            ]
        )->assertRedirect();

        $section->refresh();
        $this->assertSame('JSON Updated About', $section->content['heading']);
        $this->assertSame('ISO-CERTIFIED', $section->content['custom_meta_badge']);

        // Admin page view reflects JSON edits in structured inputs AND structured edits in formatted JSON
        $showResp = $this->actingAs($this->user)->get(route('websites.pages.show', [$this->website, $this->page]));
        $showResp->assertStatus(200);
        $showResp->assertSee('JSON Updated About');
        $showResp->assertSee('ISO-CERTIFIED');
    }

    public function test_16_to_18_all_13_blade_components_render_safely_including_missing_optional_fields_and_unknown_types(): void
    {
        $this->seed(ThemeSeeder::class);
        $this->seed(TemplateSeeder::class);

        $theme = Theme::where('slug', 'modern')->firstOrFail();
        $template = Template::where('slug', 'business-blueprint')->firstOrFail();

        $this->website->update(['template_id' => $template->id]);
        WebsiteThemeSetting::create([
            'website_id' => $this->website->id,
            'theme_id' => $theme->id,
            'setting_key' => 'active_theme',
            'setting_value' => 'active',
        ]);
        $this->page->update(['template_id' => $template->id]);

        $all13Payloads = [
            ['header', ['site_title' => 'Acme Header', 'nav_links' => [['label' => 'Home', 'url' => '/', 'visible' => true]]]],
            ['hero', ['heading' => 'HeroHeadlineMarker', 'subheading' => 'Sub']],
            ['about', ['heading' => 'AboutHeadlineMarker', 'description' => 'About story']],
            ['services', ['heading' => 'ServicesMarker', 'items' => [['title' => 'Cloud Audit', 'description' => 'Deep check']]]],
            ['features', ['heading' => 'FeaturesMarker', 'items' => [['title' => 'Edge Speed', 'description' => 'Fast globally']]]],
            ['testimonials', ['heading' => 'TestimonialsMarker', 'items' => [['name' => 'Jane Doe', 'designation' => 'CTO', 'content' => 'Reliable!', 'rating' => 5]]]],
            ['pricing', ['heading' => 'PricingMarker', 'items' => [['name' => 'Scale Plan', 'price' => '$79', 'features' => ['SSO', 'Audit']]]]],
            ['faq', ['heading' => 'FaqMarker', 'items' => [['question' => 'Is it isolated?', 'answer' => 'Yes per tenant.']]]],
            ['cta', ['heading' => 'CtaMarker', 'button_text' => 'Start Trial', 'button_url' => '/trial']],
            ['contact', ['heading' => 'ContactMarker', 'email' => 'team@acme.test', 'show_contact_form' => true]],
            ['gallery', ['heading' => 'GalleryMarker', 'items' => [['title' => 'Campus View', 'description' => 'HQ photo']]]],
            ['text', ['heading' => 'TextSectionMarker', 'body' => '<p>Formatted <strong>prose</strong> safely rendered.<script>alert(9)</script></p>']],
            ['footer', ['description' => 'FooterSummaryMarker', 'copyright_text' => 'Copyright 2026 Acme']],
        ];

        $order = 1;
        foreach ($all13Payloads as [$type, $content]) {
            PageSection::create([
                'page_id' => $this->page->id,
                'section_name' => ucfirst($type).' Block',
                'section_type' => $type,
                'content' => $content,
                'sort_order' => $order++,
                'status' => 1,
            ]);
        }

        // Empty optional fields section + unknown section type
        PageSection::create([
            'page_id' => $this->page->id,
            'section_name' => 'Empty Optional Hero',
            'section_type' => 'hero',
            'content' => [],
            'sort_order' => $order++,
            'status' => 1,
        ]);
        PageSection::create([
            'page_id' => $this->page->id,
            'section_name' => 'Unknown Widget',
            'section_type' => 'legacy_unknown_block',
            'content' => ['heading' => 'UnknownSafeFallbackMarker'],
            'sort_order' => $order++,
            'status' => 1,
        ]);

        $resp = $this->actingAs($this->user)->get(route('websites.pages.preview', [$this->website, $this->page]));
        $resp->assertStatus(200);

        $resp->assertSee('Acme Header');
        $resp->assertSee('HeroHeadlineMarker');
        $resp->assertSee('AboutHeadlineMarker');
        $resp->assertSee('ServicesMarker');
        $resp->assertSee('FeaturesMarker');
        $resp->assertSee('TestimonialsMarker');
        $resp->assertSee('PricingMarker');
        $resp->assertSee('FaqMarker');
        $resp->assertSee('CtaMarker');
        $resp->assertSee('ContactMarker');
        $resp->assertSee('GalleryMarker');
        $resp->assertSee('TextSectionMarker');
        $resp->assertSee('FooterSummaryMarker');
        $resp->assertSee('UnknownSafeFallbackMarker');
        $resp->assertDontSee('<script>alert(9)</script>', false);
    }

    public function test_19_to_24_blueprint_initialization_sync_preservation_and_tenant_security(): void
    {
        $this->seed(TemplateSeeder::class);
        $business = Template::where('slug', 'business-blueprint')->firstOrFail();
        $portfolio = Template::where('slug', 'portfolio-blueprint')->firstOrFail();

        // Setup isolated tenant sqlite DB for sync preservation check
        $testDir = storage_path('framework/testing');
        if (! File::exists($testDir)) {
            File::makeDirectory($testDir, 0755, true);
        }
        $sqlitePath = "{$testDir}/section_sync_".md5(microtime(true)).'.sqlite';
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
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_indexable')->default(true);
            $table->timestamps();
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
        DB::purge('tenant');

        WebsiteDatabaseConnection::create([
            'website_id' => $this->website->id,
            'driver' => 'sqlite',
            'host' => '127.0.0.1',
            'port' => 3306,
            'database' => $sqlitePath,
            'username' => 'root',
            'password' => '',
        ]);

        // Create page with initialize_from_template=1 -> seeds sections from blueprint
        $this->actingAs($this->user)->post(route('websites.pages.store', $this->website), [
            'title' => 'Services Blueprint Page',
            'slug' => 'services-blueprint-page',
            'page_type' => 'landing',
            'template_id' => $business->id,
            'initialize_from_template' => '1',
            'status' => 1,
        ])->assertRedirect();

        $bpPage = Page::where('website_id', $this->website->id)->where('slug', 'services-blueprint-page')->firstOrFail();
        $initialCount = $bpPage->sections()->count();
        $this->assertGreaterThan(0, $initialCount);

        // Sync twice and verify zero duplicate sections in tenant DB
        app(PageSyncService::class)->syncPageToTenant($bpPage, $this->website);
        app(PageSyncService::class)->syncPageToTenant($bpPage, $this->website);

        TenantConnection::configure($this->website, switchDefault: false);
        $this->assertSame($initialCount, DB::connection('tenant')->table('page_sections')->count());
        DB::purge('tenant');

        // Switching template preserves existing sections cleanly
        $this->actingAs($this->user)->put(route('websites.pages.update', [$this->website, $bpPage]), [
            'title' => 'Services Blueprint Page',
            'slug' => 'services-blueprint-page',
            'page_type' => 'landing',
            'template_id' => $portfolio->id,
            'status' => 1,
        ])->assertRedirect();
        $this->assertSame($initialCount, $bpPage->sections()->count());

        // Cross-website section isolation
        $otherWebsite = Website::factory()->create(['customer_id' => $this->customer->id]);
        $targetSection = $bpPage->sections()->firstOrFail();
        $this->actingAs($this->user)->post(
            route('websites.pages.sections.duplicate', [$otherWebsite, $bpPage, $targetSection])
        )->assertStatus(404);
        $this->actingAs($this->user)->patch(
            route('websites.pages.sections.toggle', [$otherWebsite, $bpPage, $targetSection])
        )->assertStatus(404);

        // Unauthorized guest blocked from mutating sections
        auth()->logout();
        $this->post(route('websites.pages.sections.store', [$this->website, $this->page]), [])
            ->assertRedirect(route('login'));

        // Policy-denied user blocked from mutating sections
        Gate::policy(Website::class, (new class
        {
            public function update(User $user, Website $website): bool
            {
                return false;
            }
        })::class);

        $this->actingAs($this->user)->delete(
            route('websites.pages.sections.destroy', [$this->website, $bpPage, $targetSection])
        )->assertStatus(403);
    }
}
