<?php

namespace Tests\Feature;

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
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class WebsiteManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
    }

    /**
     * 1. Website creation with customer, template, theme, protocol, and template pages.
     */
    public function test_website_creation_persists_website_and_relationships(): void
    {
        $customer = Customer::factory()->create(['name' => 'Acme Holdings']);
        $template = Template::factory()->create(['template_name' => 'Enterprise SaaS']);
        $theme = Theme::factory()->create(['theme_name' => 'Cobalt Studio']);

        $templatePage = Page::factory()->create([
            'website_id' => null,
            'template_id' => $template->id,
            'is_template' => true,
            'title' => 'Template Home',
            'slug' => 'template-home',
            'is_homepage' => true,
        ]);
        PageSection::factory()->create([
            'page_id' => $templatePage->id,
            'section_name' => 'Hero Block',
        ]);

        $response = $this->actingAs($this->admin)->post(route('websites.store'), [
            'website_name' => 'Acme Flagship',
            'domain' => 'https://ACME-Flagship.com/',
            'protocol' => 'https',
            'provider' => 'aws',
            'customer_id' => $customer->id,
            'template_id' => $template->id,
            'theme_id' => $theme->id,
            'description' => 'Corporate flagship site.',
            'notes' => 'Managed cluster.',
            'status_submitted' => '1',
            'status' => '1',
            'selected_pages' => ['template-home'],
        ]);

        $response->assertRedirect(route('websites.index'));
        $response->assertSessionHas('success');

        $website = Website::where('domain', 'acme-flagship.com')->firstOrFail();

        $this->assertSame('Acme Flagship', $website->website_name);
        $this->assertSame($customer->id, $website->customer_id);
        $this->assertSame($template->id, $website->template_id);
        $this->assertSame(1, $website->status);
        $this->assertSame('https', $website->protocol);

        $this->assertDatabaseHas('domains', [
            'tenant_id' => $website->id,
            'domain' => 'acme-flagship.com',
            'protocol' => 'https',
            'is_primary' => true,
        ]);

        $this->assertDatabaseHas('website_theme_settings', [
            'website_id' => $website->id,
            'theme_id' => $theme->id,
            'setting_key' => 'active_theme',
            'setting_value' => 'active',
        ]);

        $this->assertDatabaseHas('pages', [
            'website_id' => $website->id,
            'slug' => 'template-home',
            'title' => 'Template Home',
        ]);
    }

    /**
     * 2. Website listing displays registered websites and quick status controls.
     */
    public function test_website_listing_displays_websites_and_quick_status_actions(): void
    {
        $customer = Customer::factory()->create(['name' => 'Horizon Labs']);
        $activeSite = Website::factory()->create([
            'customer_id' => $customer->id,
            'website_name' => 'Horizon Active Site',
            'domain' => 'horizon-active.io',
            'provider' => 'cloud',
            'status' => 1,
        ]);
        $inactiveSite = Website::factory()->create([
            'website_name' => 'Horizon Inactive Site',
            'domain' => 'horizon-inactive.io',
            'provider' => 'aws',
            'status' => 0,
        ]);

        $response = $this->actingAs($this->admin)->get(route('websites.index'));

        $response->assertOk();
        $response->assertSee('Horizon Active Site');
        $response->assertSee('horizon-active.io');
        $response->assertSee('Horizon Labs');
        $response->assertSee('Horizon Inactive Site');
        $response->assertSee(route('websites.status', $activeSite), false);
        $response->assertSee(route('websites.status', $inactiveSite), false);
    }

    /**
     * 3. Website details workspace displays complete and accurate metadata without credentials.
     */
    public function test_website_details_workspace_displays_accurate_information(): void
    {
        $customer = Customer::factory()->create(['name' => 'Vertex Global']);
        $template = Template::factory()->create(['template_name' => 'Vertex Blueprint']);
        $theme = Theme::factory()->create(['theme_name' => 'Vertex Dark']);

        $website = Website::factory()->create([
            'customer_id' => $customer->id,
            'template_id' => $template->id,
            'website_name' => 'Vertex Hub',
            'domain' => 'vertexhub.io',
            'provider' => 'digitalocean',
            'status' => 1,
            'provisioning_status' => 'provisioned',
        ]);

        Domain::factory()->create([
            'tenant_id' => $website->id,
            'domain' => 'vertexhub.io',
            'protocol' => Domain::PROTOCOL_HTTP,
            'is_primary' => true,
            'ssl_enabled' => false,
        ]);

        WebsiteThemeSetting::create([
            'website_id' => $website->id,
            'theme_id' => $theme->id,
            'setting_key' => 'active_theme',
            'setting_value' => 'active',
        ]);

        WebsiteDatabaseConnection::factory()->create([
            'website_id' => $website->id,
            'driver' => 'mysql',
            'host' => '10.0.0.25',
            'port' => 3306,
            'database' => 'cbh_vertex_db',
            'username' => 'vertex_user',
            'password' => 'super-secret-password-999',
        ]);

        $response = $this->actingAs($this->admin)->get(route('websites.show', $website));

        $response->assertOk();
        $response->assertSee('Vertex Hub');
        $response->assertSee('http://vertexhub.io');
        $response->assertSee('Active');
        $response->assertSee('Vertex Global');
        $response->assertSee('Vertex Blueprint');
        $response->assertSee('Vertex Dark');
        $response->assertSee('vertexhub.io');
        $response->assertSee('HTTP');
        $response->assertSee('Provisioned');
        $response->assertSee('Connected');
        $response->assertSee('cbh_vertex_db');
        $response->assertDontSee('super-secret-password-999');
    }

    /**
     * 4. Website editing renders form with status_submitted and updates website & relationships.
     */
    public function test_website_editing_updates_details_and_relationships(): void
    {
        $customerA = Customer::factory()->create(['name' => 'Customer Alpha']);
        $customerB = Customer::factory()->create(['name' => 'Customer Beta']);
        $templateA = Template::factory()->create(['template_name' => 'Template Alpha']);
        $templateB = Template::factory()->create(['template_name' => 'Template Beta']);
        $themeA = Theme::factory()->create(['theme_name' => 'Theme Alpha']);
        $themeB = Theme::factory()->create(['theme_name' => 'Theme Beta']);

        $website = Website::factory()->create([
            'customer_id' => $customerA->id,
            'template_id' => $templateA->id,
            'website_name' => 'Editable Site',
            'domain' => 'editable.io',
            'provider' => 'cloud',
            'status' => 1,
        ]);
        Domain::factory()->create([
            'tenant_id' => $website->id,
            'domain' => 'editable.io',
            'protocol' => 'https',
            'is_primary' => true,
        ]);
        WebsiteThemeSetting::create([
            'website_id' => $website->id,
            'theme_id' => $themeA->id,
            'setting_key' => 'active_theme',
            'setting_value' => 'active',
        ]);

        $editResponse = $this->actingAs($this->admin)->get(route('websites.edit', $website));
        $editResponse->assertOk();
        $editResponse->assertSee('name="status_submitted"', false);

        $updateResponse = $this->actingAs($this->admin)->put(route('websites.update', $website), [
            'website_name' => 'Edited Site Pro',
            'domain' => 'editedsite.io',
            'protocol' => 'http',
            'provider' => 'vercel',
            'customer_id' => $customerB->id,
            'template_id' => $templateB->id,
            'theme_id' => $themeB->id,
            'description' => 'Updated description',
            'notes' => 'Updated notes',
            'status_submitted' => '1',
            'status' => '1',
        ]);

        $updateResponse->assertRedirect(route('websites.show', $website));
        $updateResponse->assertSessionHas('success');

        $website->refresh();
        $this->assertSame('Edited Site Pro', $website->website_name);
        $this->assertSame('editedsite.io', $website->domain);
        $this->assertSame('http', $website->protocol);
        $this->assertSame('vercel', $website->provider);
        $this->assertSame($customerB->id, $website->customer_id);
        $this->assertSame($templateB->id, $website->template_id);
        $this->assertSame(1, $website->status);

        $this->assertDatabaseHas('website_theme_settings', [
            'website_id' => $website->id,
            'theme_id' => $themeB->id,
            'setting_key' => 'active_theme',
        ]);
    }

    /**
     * 5. Website deletion cascades related records without removing shared customer/template/theme.
     */
    public function test_website_deletion_removes_website_and_preserves_shared_parents(): void
    {
        $customer = Customer::factory()->create();
        $template = Template::factory()->create();
        $theme = Theme::factory()->create();

        $website = Website::factory()->create([
            'customer_id' => $customer->id,
            'template_id' => $template->id,
        ]);
        $domain = Domain::factory()->create(['tenant_id' => $website->id, 'domain' => $website->domain]);
        $page = Page::factory()->create(['website_id' => $website->id]);
        $setting = Setting::factory()->create(['website_id' => $website->id]);
        $meta = Metadata::factory()->create(['website_id' => $website->id]);
        $themeSetting = WebsiteThemeSetting::create([
            'website_id' => $website->id,
            'theme_id' => $theme->id,
            'setting_key' => 'active_theme',
            'setting_value' => 'active',
        ]);
        $dbConn = WebsiteDatabaseConnection::factory()->create(['website_id' => $website->id]);

        $response = $this->actingAs($this->admin)->delete(route('websites.destroy', $website));

        $response->assertRedirect(route('websites.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseMissing('websites', ['id' => $website->id]);
        $this->assertDatabaseMissing('domains', ['id' => $domain->id]);
        $this->assertDatabaseMissing('pages', ['id' => $page->id]);
        $this->assertDatabaseMissing('settings', ['id' => $setting->id]);
        $this->assertDatabaseMissing('metadata', ['id' => $meta->id]);
        $this->assertDatabaseMissing('website_theme_settings', ['id' => $themeSetting->id]);
        $this->assertDatabaseMissing('website_database_connections', ['id' => $dbConn->id]);

        $this->assertModelExists($customer);
        $this->assertModelExists($template);
        $this->assertModelExists($theme);
    }

    /**
     * 6. Website activation via Create and Edit forms with checked switch.
     */
    public function test_website_activation_via_create_and_edit_forms(): void
    {
        $createView = $this->actingAs($this->admin)->get(route('websites.create'));
        $createView->assertOk();
        $createView->assertSee('name="status_submitted"', false);

        // Create active website with switch checked
        $this->actingAs($this->admin)->post(route('websites.store'), [
            'website_name' => 'Activated On Create',
            'domain' => 'activate-create.io',
            'provider' => 'cloud',
            'status_submitted' => '1',
            'status' => '1',
        ])->assertRedirect(route('websites.index'));

        $created = Website::where('domain', 'activate-create.io')->firstOrFail();
        $this->assertSame(1, $created->status);

        // Activate an inactive website via Edit form
        $inactive = Website::factory()->create(['status' => 0, 'domain' => 'activate-edit.io']);

        $this->actingAs($this->admin)->put(route('websites.update', $inactive), [
            'website_name' => $inactive->website_name,
            'domain' => $inactive->domain,
            'provider' => $inactive->provider,
            'status_submitted' => '1',
            'status' => '1',
        ])->assertRedirect(route('websites.show', $inactive));

        $inactive->refresh();
        $this->assertSame(1, $inactive->status);

        $showResponse = $this->actingAs($this->admin)->get(route('websites.show', $inactive));
        $showResponse->assertOk();
        $showResponse->assertSee('Active');
    }

    /**
     * 7. Website deactivation via Create and Edit forms when switch is unchecked.
     */
    public function test_website_deactivation_via_create_and_edit_forms_when_switch_unchecked(): void
    {
        // Create inactive website (status_submitted=1, checkbox unchecked -> status omitted)
        $this->actingAs($this->admin)->post(route('websites.store'), [
            'website_name' => 'Inactive On Create',
            'domain' => 'inactive-create.io',
            'provider' => 'cloud',
            'status_submitted' => '1',
        ])->assertRedirect(route('websites.index'));

        $created = Website::where('domain', 'inactive-create.io')->firstOrFail();
        $this->assertSame(0, $created->status);

        // Deactivate an active website via Edit form (status_submitted=1, checkbox unchecked -> status omitted)
        $active = Website::factory()->create(['status' => 1, 'domain' => 'deactivate-edit.io']);

        $this->actingAs($this->admin)->put(route('websites.update', $active), [
            'website_name' => $active->website_name,
            'domain' => $active->domain,
            'provider' => $active->provider,
            'status_submitted' => '1',
        ])->assertRedirect(route('websites.show', $active));

        $active->refresh();
        $this->assertSame(0, $active->status);

        $editResponse = $this->actingAs($this->admin)->get(route('websites.edit', $active));
        $editResponse->assertOk();
        $this->assertSame(0, preg_match('/<input[^>]*id="statusToggle"[^>]*checked/s', $editResponse->getContent()));

        $showResponse = $this->actingAs($this->admin)->get(route('websites.show', $active));
        $showResponse->assertOk();
        $showResponse->assertSee('Inactive');
    }

    /**
     * 8. Quick activation and deactivation from the website listing.
     */
    public function test_quick_activation_and_deactivation_from_listing(): void
    {
        $website = Website::factory()->create([
            'website_name' => 'Quick Toggle Site',
            'status' => 1,
        ]);

        // Quick deactivate
        $deactivateResponse = $this->actingAs($this->admin)
            ->from(route('websites.index'))
            ->patch(route('websites.status', $website), [
                'status' => 0,
            ]);

        $deactivateResponse->assertRedirect(route('websites.index'));
        $deactivateResponse->assertSessionHas('success');

        $website->refresh();
        $this->assertSame(0, $website->status);

        // Quick activate
        $activateResponse = $this->actingAs($this->admin)
            ->from(route('websites.index'))
            ->patch(route('websites.status', $website), [
                'status' => 1,
            ]);

        $activateResponse->assertRedirect(route('websites.index'));
        $activateResponse->assertSessionHas('success');

        $website->refresh();
        $this->assertSame(1, $website->status);
    }

    /**
     * 9. Create form loads templates and templatePages without errors.
     */
    public function test_create_form_receives_templates_and_template_pages_data(): void
    {
        $activeTemplate = Template::factory()->create([
            'template_name' => 'Modern Agency Blueprint',
            'status' => 1,
        ]);
        $inactiveTemplate = Template::factory()->create([
            'template_name' => 'Deprecated Legacy Blueprint',
            'status' => 0,
        ]);

        $templatePage = Page::factory()->create([
            'website_id' => null,
            'template_id' => $activeTemplate->id,
            'is_template' => true,
            'title' => 'Blueprint Landing Page',
            'slug' => 'blueprint-landing',
            'is_homepage' => true,
            'status' => 1,
        ]);
        PageSection::factory()->count(2)->create(['page_id' => $templatePage->id]);

        $response = $this->actingAs($this->admin)->get(route('websites.create'));

        $response->assertOk();
        $response->assertViewHas('templatePages', function ($pages) use ($templatePage): bool {
            return $pages->contains('id', $templatePage->id)
                && $pages->firstWhere('id', $templatePage->id)->relationLoaded('sections');
        });
        $response->assertSee('Modern Agency Blueprint');
        $response->assertDontSee('Deprecated Legacy Blueprint');
        $response->assertSee('Blueprint Landing Page');
        $response->assertSee('/blueprint-landing');
        $response->assertSee('2 sections');
    }

    /**
     * 10. Customer, template, theme, provider, and status filtering on website listing.
     */
    public function test_website_listing_filters_by_customer_template_theme_provider_and_status(): void
    {
        $customerA = Customer::factory()->create(['name' => 'Alpha Corp']);
        $customerB = Customer::factory()->create(['name' => 'Beta Corp']);
        $templateA = Template::factory()->create(['template_name' => 'SaaS Layout']);
        $templateB = Template::factory()->create(['template_name' => 'Blog Layout']);
        $themeA = Theme::factory()->create(['theme_name' => 'Nordic Light']);
        $themeB = Theme::factory()->create(['theme_name' => 'Obsidian Dark']);

        $targetSite = Website::factory()->create([
            'website_name' => 'Target Match Site',
            'customer_id' => $customerA->id,
            'template_id' => $templateA->id,
            'provider' => 'aws',
            'status' => 1,
        ]);
        WebsiteThemeSetting::create([
            'website_id' => $targetSite->id,
            'theme_id' => $themeA->id,
            'setting_key' => 'active_theme',
            'setting_value' => 'active',
        ]);

        $otherSite = Website::factory()->create([
            'website_name' => 'Other Mismatch Site',
            'customer_id' => $customerB->id,
            'template_id' => $templateB->id,
            'provider' => 'vercel',
            'status' => 0,
        ]);
        WebsiteThemeSetting::create([
            'website_id' => $otherSite->id,
            'theme_id' => $themeB->id,
            'setting_key' => 'active_theme',
            'setting_value' => 'active',
        ]);

        // Filter by customer_id
        $this->actingAs($this->admin)
            ->get(route('websites.index', ['customer_id' => $customerA->id]))
            ->assertOk()
            ->assertSee('Target Match Site')
            ->assertDontSee('Other Mismatch Site');

        // Filter by template_id
        $this->actingAs($this->admin)
            ->get(route('websites.index', ['template_id' => $templateA->id]))
            ->assertOk()
            ->assertSee('Target Match Site')
            ->assertDontSee('Other Mismatch Site');

        // Filter by theme_id
        $this->actingAs($this->admin)
            ->get(route('websites.index', ['theme_id' => $themeA->id]))
            ->assertOk()
            ->assertSee('Target Match Site')
            ->assertDontSee('Other Mismatch Site');

        // Filter by status
        $this->actingAs($this->admin)
            ->get(route('websites.index', ['status' => '0']))
            ->assertOk()
            ->assertSee('Other Mismatch Site')
            ->assertDontSee('Target Match Site');

        // Combined filters
        $this->actingAs($this->admin)
            ->get(route('websites.index', [
                'customer_id' => $customerA->id,
                'template_id' => $templateA->id,
                'theme_id' => $themeA->id,
                'provider' => 'aws',
                'status' => '1',
            ]))
            ->assertOk()
            ->assertSee('Target Match Site')
            ->assertDontSee('Other Mismatch Site');
    }

    /**
     * 11. Search across website fields/relations and pagination preservation.
     */
    public function test_search_and_pagination_preserve_filters(): void
    {
        $customer = Customer::factory()->create(['name' => 'UniqueSearchCustomer']);

        for ($i = 1; $i <= 12; $i++) {
            Website::factory()->create([
                'customer_id' => $customer->id,
                'website_name' => sprintf('Searchable Site %02d', $i),
                'domain' => sprintf('searchable-%02d.io', $i),
                'status' => 1,
            ]);
        }

        Website::factory()->create([
            'website_name' => 'Unrelated Archive',
            'domain' => 'unrelated.io',
            'status' => 0,
        ]);

        $page1 = $this->actingAs($this->admin)->get(route('websites.index', [
            'search' => 'UniqueSearchCustomer',
            'customer_id' => $customer->id,
            'status' => '1',
        ]));

        $page1->assertOk();
        $page1->assertSee('Searchable Site 12');
        $page1->assertDontSee('Unrelated Archive');
        $page1->assertSee('customer_id='.$customer->id);
        $page1->assertSee('page=2');

        $page2 = $this->actingAs($this->admin)->get(route('websites.index', [
            'search' => 'UniqueSearchCustomer',
            'customer_id' => $customer->id,
            'status' => '1',
            'page' => 2,
        ]));

        $page2->assertOk();
        $page2->assertSee('Searchable Site 01');
        $page2->assertSee('Searchable Site 02');
    }

    /**
     * 12. Media directory cleanup removes only deleted website files and handles missing/failing storage safely.
     */
    public function test_website_deletion_cleans_up_only_deleted_website_media_directory(): void
    {
        Storage::fake('public');

        $websiteA = Website::factory()->create(['domain' => 'cleanup-a.io']);
        $websiteB = Website::factory()->create(['domain' => 'cleanup-b.io']);

        $fileA = UploadedFile::fake()->image('hero-a.png');
        $fileB = UploadedFile::fake()->image('hero-b.png');

        $this->actingAs($this->admin)->post(route('websites.media.store', $websiteA), ['file' => $fileA]);
        $this->actingAs($this->admin)->post(route('websites.media.store', $websiteB), ['file' => $fileB]);

        $mediaA = $websiteA->media()->firstOrFail();
        $mediaB = $websiteB->media()->firstOrFail();

        Storage::disk('public')->assertExists($mediaA->file_path);
        Storage::disk('public')->assertExists($mediaB->file_path);

        // Delete Website A
        $this->actingAs($this->admin)
            ->delete(route('websites.destroy', $websiteA))
            ->assertRedirect(route('websites.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('websites', ['id' => $websiteA->id]);
        $this->assertDatabaseMissing('media', ['id' => $mediaA->id]);
        Storage::disk('public')->assertMissing($mediaA->file_path);
        $this->assertFalse(Storage::disk('public')->directoryExists("websites/{$websiteA->id}"));

        // Website B directory and media remain intact
        $this->assertModelExists($websiteB);
        $this->assertModelExists($mediaB);
        Storage::disk('public')->assertExists($mediaB->file_path);
        $this->assertTrue(Storage::disk('public')->directoryExists("websites/{$websiteB->id}"));

        // Deleting a website with no directory on disk succeeds safely
        $websiteWithoutMedia = Website::factory()->create(['domain' => 'nomedia.io']);
        $this->actingAs($this->admin)
            ->delete(route('websites.destroy', $websiteWithoutMedia))
            ->assertRedirect(route('websites.index'))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('websites', ['id' => $websiteWithoutMedia->id]);
    }

    /**
     * 12b. Storage cleanup failure during website deletion does not crash and reports safely.
     */
    public function test_website_deletion_handles_storage_cleanup_failure_safely(): void
    {
        $website = Website::factory()->create(['website_name' => 'Storage Failure Site']);

        $mockDisk = $this->createMock(FilesystemAdapter::class);
        $mockDisk->method('directoryExists')->willReturn(true);
        $mockDisk->method('deleteDirectory')->willThrowException(new RuntimeException('Disk I/O error'));

        Storage::shouldReceive('disk')->with('public')->andReturn($mockDisk);

        $response = $this->actingAs($this->admin)->delete(route('websites.destroy', $website));

        $response->assertRedirect(route('websites.index'));
        $response->assertSessionHas('warning');
        $this->assertDatabaseMissing('websites', ['id' => $website->id]);
    }

    /**
     * 13. Unauthorized website modification and deletion are blocked.
     */
    public function test_unauthorized_website_modification_and_deletion_are_blocked(): void
    {
        $website = Website::factory()->create([
            'website_name' => 'Protected Site',
            'domain' => 'protected.io',
            'status' => 1,
        ]);

        // Unauthenticated requests are blocked
        $this->patch(route('websites.status', $website), ['status' => 0])
            ->assertRedirect(route('login'));
        $this->patchJson(route('websites.status', $website), ['status' => 0])
            ->assertUnauthorized();

        // Authenticated user denied by authorization policy/gate
        Gate::before(fn () => false);

        $this->actingAs($this->admin)
            ->put(route('websites.update', $website), [
                'website_name' => 'Hijacked Name',
                'domain' => 'protected.io',
                'provider' => 'cloud',
            ])
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->patch(route('websites.status', $website), ['status' => 0])
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->delete(route('websites.destroy', $website))
            ->assertForbidden();

        $website->refresh();
        $this->assertSame('Protected Site', $website->website_name);
        $this->assertSame(1, $website->status);
    }

    /**
     * 14. Invalid status values are rejected on store, update, and quick status actions.
     */
    public function test_invalid_status_validation_rejects_unsupported_values(): void
    {
        $website = Website::factory()->create(['status' => 1]);

        $this->actingAs($this->admin)->post(route('websites.store'), [
            'website_name' => 'Invalid Status Create',
            'domain' => 'invalid-status-create.io',
            'provider' => 'cloud',
            'status' => 'invalid',
        ])->assertSessionHasErrors('status');

        $this->actingAs($this->admin)->post(route('websites.store'), [
            'website_name' => 'Out Of Range Status Create',
            'domain' => 'range-status-create.io',
            'provider' => 'cloud',
            'status' => 2,
        ])->assertSessionHasErrors('status');

        $this->actingAs($this->admin)->put(route('websites.update', $website), [
            'website_name' => $website->website_name,
            'domain' => $website->domain,
            'provider' => $website->provider,
            'status' => 'active',
        ])->assertSessionHasErrors('status');

        $this->actingAs($this->admin)->patch(route('websites.status', $website), [
            'status' => 99,
        ])->assertSessionHasErrors('status');

        $this->actingAs($this->admin)->patch(route('websites.status', $website), [])
            ->assertSessionHasErrors('status');

        $website->refresh();
        $this->assertSame(1, $website->status);
    }

    /**
     * 15. Invalid customer, template, theme, and protocol references are rejected.
     */
    public function test_invalid_customer_template_theme_and_protocol_references_are_rejected(): void
    {
        $website = Website::factory()->create();

        $this->actingAs($this->admin)->post(route('websites.store'), [
            'website_name' => 'Bad References Site',
            'domain' => 'badrefs.io',
            'provider' => 'cloud',
            'protocol' => 'ftp',
            'customer_id' => 999999,
            'template_id' => 999999,
            'theme_id' => 999999,
        ])->assertSessionHasErrors(['protocol', 'customer_id', 'template_id', 'theme_id']);

        $this->actingAs($this->admin)->put(route('websites.update', $website), [
            'website_name' => $website->website_name,
            'domain' => $website->domain,
            'provider' => $website->provider,
            'protocol' => 'ssh',
            'customer_id' => 999999,
            'template_id' => 999999,
            'theme_id' => 999999,
        ])->assertSessionHasErrors(['protocol', 'customer_id', 'template_id', 'theme_id']);
    }
}
