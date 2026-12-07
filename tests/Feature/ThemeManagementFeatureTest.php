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
use App\Services\StyleResolverService;
use Database\Seeders\ThemeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ThemeManagementFeatureTest extends TestCase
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
     * Create a tenant SQLite database wired to a website for isolated public page rendering tests.
     *
     * @param  list<array{section_name: string, section_type: string, content: array<string, mixed>, sort_order: int}>  $sections
     */
    protected function createTenantWebsiteWithPage(
        string $domainName,
        string $pageTitle = 'Tenant Home',
        string $pageSlug = 'home',
        array $sections = []
    ): Website {
        $testDir = storage_path('framework/testing');
        if (! File::exists($testDir)) {
            File::makeDirectory($testDir, 0755, true);
        }

        $sqlitePath = "{$testDir}/theme_test_".md5($domainName.microtime(true)).'.sqlite';
        touch($sqlitePath);
        $this->tempSqlitePaths[] = $sqlitePath;

        TenantConnection::configureRaw('sqlite', '127.0.0.1', 3306, $sqlitePath, 'root', '');

        Schema::connection('tenant')->create('pages', function ($table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('central_page_id')->nullable();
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
            'title' => $pageTitle,
            'slug' => $pageSlug,
            'page_type' => 'landing',
            'is_homepage' => 1,
            'status' => 1,
            'content' => 'Independent tenant content body.',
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
            'website_name' => 'Site '.strtoupper(substr(md5($domainName), 0, 5)),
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

        return $website;
    }

    public function test_seeded_core_themes_exist_with_valid_structured_appearance(): void
    {
        $this->seed(ThemeSeeder::class);

        $expectedSlugs = ['gothic', 'modern', 'elegant', 'minimal'];

        foreach ($expectedSlugs as $slug) {
            $theme = Theme::where('slug', $slug)->first();
            $this->assertNotNull($theme, "Expected seeded theme '{$slug}' to exist.");
            $this->assertSame(1, $theme->status);
            $this->assertIsArray($theme->appearance);
            $this->assertSame($slug, $theme->appearance['theme_type'] ?? null);
            $this->assertArrayHasKey('palette', $theme->appearance);
            $this->assertArrayHasKey('typography', $theme->appearance);
            $this->assertArrayHasKey('layout', $theme->appearance);
            $this->assertArrayHasKey('components', $theme->appearance);
        }
    }

    public function test_each_theme_resolves_to_its_own_blade_layout_css_and_tokens(): void
    {
        $this->seed(ThemeSeeder::class);

        /** @var StyleResolverService $resolver */
        $resolver = app(StyleResolverService::class);

        $layoutsSeen = [];
        $stylesheetsSeen = [];
        $primariesSeen = [];

        foreach (['gothic', 'modern', 'elegant', 'minimal'] as $slug) {
            $theme = Theme::where('slug', $slug)->firstOrFail();
            $resolved = $resolver->resolveForTheme($theme);

            $this->assertSame($slug, $resolved['theme_type']);
            $this->assertSame("themes.{$slug}.layout", $resolved['layout_view']);
            $this->assertTrue(view()->exists($resolved['layout_view']), "Missing Blade layout for {$slug}");

            $this->assertSame("css/themes/{$slug}.css", $resolved['stylesheet']);
            $this->assertFileExists(public_path($resolved['stylesheet']), "Missing CSS file for {$slug}");

            $layoutsSeen[] = $resolved['layout_view'];
            $stylesheetsSeen[] = $resolved['stylesheet'];
            $primariesSeen[] = $resolved['tokens']['--cbh-theme-primary'] ?? null;
        }

        $this->assertCount(4, array_unique($layoutsSeen));
        $this->assertCount(4, array_unique($stylesheetsSeen));
        $this->assertCount(4, array_unique(array_filter($primariesSeen)));
    }

    public function test_theme_create_and_update_saves_and_validates_appearance_json(): void
    {
        $payload = [
            'theme_name' => 'Crimson Cathedral',
            'slug' => 'crimson-cathedral',
            'theme_type' => 'gothic',
            'description' => 'Custom gothic variant',
            'version' => '1.2.0',
            'status' => 1,
            'appearance_json' => json_encode([
                'theme_type' => 'gothic',
                'palette_key' => 'obsidian-crimson',
                'palette' => [
                    'primary' => '#7f1d1d',
                    'secondary' => '#2b1215',
                    'accent' => '#d4af37',
                    'background' => '#0f0a0c',
                    'surface' => '#1c1216',
                    'text' => '#f5ebe0',
                    'muted' => '#b09a9e',
                ],
                'typography' => [
                    'heading_font' => 'Cinzel',
                    'body_font' => 'Cormorant Garamond',
                ],
                'layout' => [
                    'container_width' => '1140px',
                    'section_spacing' => '4.5rem',
                    'layout_mode' => 'boxed',
                    'navbar_style' => 'sticky',
                ],
                'components' => [
                    'button_style' => 'square',
                    'button_radius' => '2px',
                    'card_radius' => '4px',
                ],
            ], JSON_PRETTY_PRINT),
        ];

        $response = $this->actingAs($this->user)->post(route('themes.store'), $payload);
        $response->assertRedirect(route('themes.index'));

        $theme = Theme::where('slug', 'crimson-cathedral')->firstOrFail();
        $this->assertSame('gothic', $theme->appearance['theme_type'] ?? null);
        $this->assertSame('#7f1d1d', $theme->appearance['palette']['primary'] ?? null);
        $this->assertSame('Cinzel', $theme->appearance['typography']['heading_font'] ?? null);

        $updatePayload = [
            'theme_name' => 'Crimson Cathedral Updated',
            'slug' => 'crimson-cathedral',
            'theme_type' => 'gothic',
            'status' => 1,
            'appearance_json' => json_encode([
                'theme_type' => 'gothic',
                'palette' => [
                    'primary' => '#991b1b',
                    'accent' => '#eab308',
                    'background' => '#100b0e',
                    'surface' => '#1f161b',
                    'text' => '#f8f1ea',
                ],
            ]),
        ];

        $updateResponse = $this->actingAs($this->user)->put(route('themes.update', $theme), $updatePayload);
        $updateResponse->assertRedirect(route('themes.show', $theme));

        $theme->refresh();
        $this->assertSame('#991b1b', $theme->appearance['palette']['primary'] ?? null);
    }

    public function test_invalid_appearance_json_or_unsafe_css_is_rejected(): void
    {
        $this->seed(ThemeSeeder::class);
        $theme = Theme::where('slug', 'modern')->firstOrFail();

        $badJsonResponse = $this->actingAs($this->user)
            ->from(route('themes.edit', $theme))
            ->put(route('themes.update', $theme), [
                'theme_name' => $theme->theme_name,
                'slug' => $theme->slug,
                'status' => 1,
                'appearance_json' => '{invalid-json',
            ]);

        $badJsonResponse->assertRedirect(route('themes.edit', $theme));
        $badJsonResponse->assertSessionHasErrors('appearance_json');

        $badColorResponse = $this->actingAs($this->user)
            ->from(route('themes.create'))
            ->post(route('themes.store'), [
                'theme_name' => 'Bad Color Theme',
                'slug' => 'bad-color-theme',
                'status' => 1,
                'appearance_json' => json_encode([
                    'theme_type' => 'modern',
                    'palette' => [
                        'primary' => 'not-a-color',
                    ],
                ]),
            ]);

        $badColorResponse->assertRedirect(route('themes.create'));
        $badColorResponse->assertSessionHasErrors('appearance_json');

        $unsafeCssResponse = $this->actingAs($this->user)
            ->from(route('themes.create'))
            ->post(route('themes.store'), [
                'theme_name' => 'Unsafe Script Theme',
                'slug' => 'unsafe-script-theme',
                'status' => 1,
                'appearance_json' => json_encode([
                    'theme_type' => 'minimal',
                    'custom_css' => 'body { background: url(javascript:alert(1)); } </style><script>alert(1)</script>',
                ]),
            ]);

        $unsafeCssResponse->assertRedirect(route('themes.create'));
        $unsafeCssResponse->assertSessionHasErrors('appearance_json');
    }

    public function test_updating_unrelated_theme_fields_preserves_existing_appearance_json(): void
    {
        $this->seed(ThemeSeeder::class);
        $theme = Theme::where('slug', 'elegant')->firstOrFail();
        $originalAppearance = $theme->appearance;

        $response = $this->actingAs($this->user)->put(route('themes.update', $theme), [
            'theme_name' => 'Elegant Editorial Edition',
            'slug' => 'elegant',
            'description' => 'Updated marketing copy only.',
            'version' => '2.0.0',
            'status' => 1,
        ]);

        $response->assertRedirect(route('themes.show', $theme));

        $theme->refresh();
        $this->assertSame('Elegant Editorial Edition', $theme->theme_name);
        $this->assertSame($originalAppearance, $theme->appearance);
    }

    public function test_assigning_and_switching_website_theme_updates_resolved_layout_and_invalidates_cache(): void
    {
        $this->seed(ThemeSeeder::class);

        $gothic = Theme::where('slug', 'gothic')->firstOrFail();
        $elegant = Theme::where('slug', 'elegant')->firstOrFail();

        $website = $this->createTenantWebsiteWithPage('obsidian-switch.test', 'Sanctuary Welcome', 'home', [
            [
                'section_name' => 'Hero Intro',
                'section_type' => 'hero',
                'content' => ['heading' => 'Dark Architecture', 'body' => 'Built with precision.'],
                'sort_order' => 1,
            ],
        ]);

        // Assign Gothic theme
        $this->actingAs($this->user)->post(route('websites.theme.set_active', $website), [
            'theme_id' => $gothic->id,
        ])->assertRedirect(route('websites.theme.index', $website));

        $firstRender = $this->get('http://obsidian-switch.test/site-page/home');
        $firstRender->assertStatus(200);
        $firstRender->assertSee('data-theme="gothic"', false);
        $firstRender->assertSee('css/themes/gothic.css', false);
        $firstRender->assertSee('Dark Architecture');

        // Switch active theme to Elegant and verify cache invalidation updates live output
        $this->actingAs($this->user)->post('http://localhost'.route('websites.theme.set_active', $website, false), [
            'theme_id' => $elegant->id,
        ])->assertRedirect('http://localhost'.route('websites.theme.index', $website, false));

        $secondRender = $this->get('http://obsidian-switch.test/site-page/home');
        $secondRender->assertStatus(200);
        $secondRender->assertSee('data-theme="elegant"', false);
        $secondRender->assertSee('css/themes/elegant.css', false);
        $secondRender->assertDontSee('css/themes/gothic.css', false);
    }

    public function test_cross_website_theme_isolation_and_per_website_overrides(): void
    {
        $this->seed(ThemeSeeder::class);

        $gothic = Theme::where('slug', 'gothic')->firstOrFail();
        $minimal = Theme::where('slug', 'minimal')->firstOrFail();

        $siteA = $this->createTenantWebsiteWithPage('alpha-gothic.test', 'Alpha Hall', 'home');
        $siteB = $this->createTenantWebsiteWithPage('beta-minimal.test', 'Beta Studio', 'home');

        WebsiteThemeSetting::create([
            'website_id' => $siteA->id,
            'theme_id' => $gothic->id,
            'setting_key' => 'active_theme',
            'setting_value' => 'active',
        ]);
        WebsiteThemeSetting::create([
            'website_id' => $siteA->id,
            'theme_id' => $gothic->id,
            'setting_key' => 'primary_color',
            'setting_value' => '#881337',
        ]);

        WebsiteThemeSetting::create([
            'website_id' => $siteB->id,
            'theme_id' => $minimal->id,
            'setting_key' => 'active_theme',
            'setting_value' => 'active',
        ]);
        WebsiteThemeSetting::create([
            'website_id' => $siteB->id,
            'theme_id' => $minimal->id,
            'setting_key' => 'primary_color',
            'setting_value' => '#18181b',
        ]);

        $responseA = $this->get('http://alpha-gothic.test/site-page/home');
        $responseA->assertStatus(200);
        $responseA->assertSee('data-theme="gothic"', false);
        $responseA->assertSee('#881337', false);
        $responseA->assertDontSee('css/themes/minimal.css', false);

        $responseB = $this->get('http://beta-minimal.test/site-page/home');
        $responseB->assertStatus(200);
        $responseB->assertSee('data-theme="minimal"', false);
        $responseB->assertSee('#18181b', false);
        $responseB->assertDontSee('#881337', false);
        $responseB->assertDontSee('css/themes/gothic.css', false);
    }

    public function test_missing_or_inactive_assigned_theme_falls_back_cleanly(): void
    {
        $this->seed(ThemeSeeder::class);

        $inactiveTheme = Theme::where('slug', 'gothic')->firstOrFail();
        $inactiveTheme->update(['status' => 0]);

        $website = $this->createTenantWebsiteWithPage('fallback-site.test', 'Fallback Page', 'home');

        WebsiteThemeSetting::create([
            'website_id' => $website->id,
            'theme_id' => $inactiveTheme->id,
            'setting_key' => 'active_theme',
            'setting_value' => 'active',
        ]);

        $response = $this->get('http://fallback-site.test/site-page/home');
        $response->assertStatus(200);
        $response->assertSee('Fallback Page');
        $response->assertDontSee('css/themes/gothic.css', false);
        $response->assertSee('css/themes/', false);
    }

    public function test_theme_preview_renders_distinct_design_system_and_palettes(): void
    {
        $this->seed(ThemeSeeder::class);

        foreach (['gothic', 'modern', 'elegant', 'minimal'] as $slug) {
            $theme = Theme::where('slug', $slug)->firstOrFail();

            $response = $this->actingAs($this->user)->get(route('themes.preview', $theme));
            $response->assertStatus(200);
            $response->assertSee("data-theme=\"{$slug}\"", false);
            $response->assertSee("css/themes/{$slug}.css", false);
            $response->assertSee($theme->theme_name);
            $response->assertSee('Typography Specimen');
        }

        // Verify predefined palette switching query param applies alternate palette token
        $gothic = Theme::where('slug', 'gothic')->firstOrFail();
        $paletteResponse = $this->actingAs($this->user)
            ->get(route('themes.preview', ['theme' => $gothic, 'palette' => 'cathedral-noir']));

        $paletteResponse->assertStatus(200);
        $paletteResponse->assertSee('#6d28d9', false);
    }

    public function test_template_structure_and_page_sections_render_within_assigned_theme(): void
    {
        $this->seed(ThemeSeeder::class);
        $modern = Theme::where('slug', 'modern')->firstOrFail();

        $template = Template::factory()->create([
            'template_name' => 'SaaS Modular Blueprint',
            'slug' => 'saas-modular-blueprint',
        ]);

        $website = Website::factory()->create([
            'customer_id' => $this->customer->id,
            'template_id' => $template->id,
            'domain' => 'modular-preview.test',
        ]);

        WebsiteThemeSetting::create([
            'website_id' => $website->id,
            'theme_id' => $modern->id,
            'setting_key' => 'active_theme',
            'setting_value' => 'active',
        ]);

        $page = Page::factory()->create([
            'website_id' => $website->id,
            'template_id' => $template->id,
            'title' => 'Modular Product Launch',
            'slug' => 'modular-product-launch',
            'status' => 1,
        ]);

        PageSection::factory()->create([
            'page_id' => $page->id,
            'section_name' => 'Hero Banner',
            'section_type' => 'hero',
            'sort_order' => 1,
            'content' => [
                'heading' => 'Launch Faster Together',
                'subheading' => 'Unified layout and design tokens.',
                'button_text' => 'Start Free',
                'button_url' => '#start',
            ],
        ]);

        PageSection::factory()->create([
            'page_id' => $page->id,
            'section_name' => 'Key Features',
            'section_type' => 'features',
            'sort_order' => 2,
            'content' => [
                'heading' => 'Core Capabilities',
                'items' => [
                    ['title' => 'Fast Rendering', 'description' => 'Zero duplicate sections.'],
                    ['title' => 'Token Driven', 'description' => 'Consistent typography and spacing.'],
                ],
            ],
        ]);

        PageSection::factory()->create([
            'page_id' => $page->id,
            'section_name' => 'Call To Action',
            'section_type' => 'cta',
            'sort_order' => 3,
            'content' => [
                'heading' => 'Ready to Upgrade?',
                'button_text' => 'Deploy Today',
                'button_url' => '#deploy',
            ],
        ]);

        $response = $this->actingAs($this->user)->get(route('pages.preview', $page->slug));
        $response->assertStatus(200);
        $response->assertSee('data-theme="modern"', false);
        $response->assertSee('css/themes/modern.css', false);
        $response->assertSee('Launch Faster Together');
        $response->assertSee('Core Capabilities');
        $response->assertSee('Fast Rendering');
        $response->assertSee('Ready to Upgrade?');
        $this->assertSame(1, substr_count($response->getContent(), 'Launch Faster Together'));
    }

    public function test_unauthorized_user_cannot_access_theme_admin_or_preview_routes(): void
    {
        $this->seed(ThemeSeeder::class);
        $theme = Theme::where('slug', 'minimal')->firstOrFail();

        $this->get(route('themes.index'))->assertRedirect(route('login'));
        $this->get(route('themes.create'))->assertRedirect(route('login'));
        $this->get(route('themes.preview', $theme))->assertRedirect(route('login'));
        $this->post(route('themes.store'), [])->assertRedirect(route('login'));
    }
}
