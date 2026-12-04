<?php

namespace Tests\Feature;

use App\Http\Middleware\TenantConnection;
use App\Models\Domain;
use App\Models\Page;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteDatabaseConnection;
use App\Services\DomainVerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Tests\TestCase;

class DomainManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Website $website;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->website = Website::factory()->create([
            'website_name' => 'Domain Test Site',
            'domain' => 'primary.example.com',
            'status' => 1,
        ]);

        Domain::factory()->create([
            'tenant_id' => $this->website->id,
            'domain' => 'primary.example.com',
            'protocol' => Domain::PROTOCOL_HTTPS,
            'is_primary' => true,
            'ssl_enabled' => false,
            'verified_at' => null,
            'status' => 1,
        ]);
    }

    /**
     * Helper to provision an isolated SQLite tenant DB for resolution middleware tests.
     */
    private function attachTenantSqliteDb(Website $website, string $filename): string
    {
        $dir = storage_path('framework/testing/domain_mgmt_dbs');
        if (! File::exists($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        $dbPath = "{$dir}/{$filename}.sqlite";
        if (File::exists($dbPath)) {
            File::delete($dbPath);
        }
        touch($dbPath);

        TenantConnection::configureRaw('sqlite', '127.0.0.1', 3306, $dbPath, 'root', '');

        Schema::connection('tenant')->create('pages', function ($table): void {
            $table->bigIncrements('id');
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('page_type')->default('standard');
            $table->boolean('is_homepage')->default(false);
            $table->tinyInteger('status')->default(1);
            $table->longText('content')->nullable();
            $table->timestamps();
        });

        DB::connection('tenant')->table('pages')->insert([
            'title' => "Home for {$website->website_name}",
            'slug' => 'home',
            'page_type' => 'landing',
            'is_homepage' => 1,
            'status' => 1,
            'content' => 'Tenant content',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::purge('tenant');

        WebsiteDatabaseConnection::create([
            'website_id' => $website->id,
            'driver' => 'sqlite',
            'host' => '127.0.0.1',
            'port' => 3306,
            'database' => $dbPath,
            'username' => 'root',
            'password' => '',
        ]);

        return $dbPath;
    }

    // -------------------------------------------------------------------------
    // 1. Domain CRUD & Canonical Field Consistency
    // -------------------------------------------------------------------------

    public function test_domain_management_views_use_canonical_domain_field_and_never_domain_name(): void
    {
        Domain::factory()->create([
            'tenant_id' => $this->website->id,
            'domain' => 'alias.example.com',
            'protocol' => Domain::PROTOCOL_HTTP,
            'is_primary' => false,
            'status' => 1,
        ]);

        $workspaceResponse = $this->actingAs($this->admin)
            ->get(route('websites.domains.index', $this->website));

        $workspaceResponse->assertOk();
        $workspaceResponse->assertSee('name="domain"', false);
        $workspaceResponse->assertDontSee('name="domain_name"', false);
        $workspaceResponse->assertSee('primary.example.com');
        $workspaceResponse->assertSee('alias.example.com');
        $workspaceResponse->assertDontSee('name="force_verify" value="1"', false);

        $globalResponse = $this->actingAs($this->admin)->get(route('domains.index'));
        $globalResponse->assertOk();
        $globalResponse->assertSee('primary.example.com');
        $globalResponse->assertSee('alias.example.com');
    }

    public function test_admin_can_create_primary_and_secondary_domains_using_canonical_domain_field(): void
    {
        // Reject payload using legacy domain_name without canonical domain
        $this->actingAs($this->admin)
            ->post(route('websites.domains.store', $this->website), [
                'domain_name' => 'wrong-field.example.com',
                'status' => 1,
            ])
            ->assertSessionHasErrors('domain');

        // Create secondary domain
        $secondaryResponse = $this->actingAs($this->admin)
            ->post(route('websites.domains.store', $this->website), [
                'domain' => 'https://SHOP.Example.COM/',
                'protocol' => 'http',
                'status' => 1,
            ]);

        $secondaryResponse->assertRedirect(route('websites.domains.index', $this->website));
        $secondaryResponse->assertSessionHas('success');

        $this->assertDatabaseHas('domains', [
            'tenant_id' => $this->website->id,
            'domain' => 'shop.example.com',
            'protocol' => 'http',
            'is_primary' => false,
            'verified_at' => null,
            'ssl_enabled' => false,
            'status' => 1,
        ]);

        // Create primary domain
        $primaryResponse = $this->actingAs($this->admin)
            ->post(route('websites.domains.store', $this->website), [
                'domain' => 'new-primary.example.com',
                'protocol' => 'https',
                'is_primary' => '1',
                'status' => 1,
            ]);

        $primaryResponse->assertRedirect(route('websites.domains.index', $this->website));

        $this->assertDatabaseHas('domains', [
            'tenant_id' => $this->website->id,
            'domain' => 'new-primary.example.com',
            'protocol' => 'https',
            'is_primary' => true,
        ]);

        $this->website->refresh();
        $this->assertSame('new-primary.example.com', $this->website->domain);
        $this->assertSame(
            0,
            Domain::where('tenant_id', $this->website->id)
                ->where('domain', 'primary.example.com')
                ->where('is_primary', true)
                ->count()
        );
    }

    public function test_admin_can_edit_and_delete_domain_and_sync_primary_domain(): void
    {
        $primaryDomain = Domain::where('domain', 'primary.example.com')->firstOrFail();
        $secondaryDomain = Domain::factory()->create([
            'tenant_id' => $this->website->id,
            'domain' => 'blog.example.com',
            'protocol' => Domain::PROTOCOL_HTTPS,
            'is_primary' => false,
            'verified_at' => now(),
            'ssl_enabled' => true,
            'status' => 1,
        ]);

        // Editing primary domain hostname syncs website.domain even when already primary
        $this->actingAs($this->admin)
            ->put(route('websites.domains.update', [$this->website, $primaryDomain]), [
                'domain' => 'renamed-primary.example.com',
                'protocol' => 'https',
                'is_primary' => '1',
                'status' => 1,
            ])
            ->assertRedirect(route('websites.domains.index', $this->website));

        $primaryDomain->refresh();
        $this->website->refresh();
        $this->assertSame('renamed-primary.example.com', $primaryDomain->domain);
        $this->assertSame('renamed-primary.example.com', $this->website->domain);
        $this->assertNull($primaryDomain->verified_at);
        $this->assertFalse($primaryDomain->ssl_enabled);

        // Editing secondary domain updates canonical field and resets verification when host changes
        $this->actingAs($this->admin)
            ->put(route('websites.domains.update', [$this->website, $secondaryDomain]), [
                'domain' => 'news.example.com',
                'protocol' => 'http',
                'status' => 0,
            ])
            ->assertRedirect(route('websites.domains.index', $this->website));

        $secondaryDomain->refresh();
        $this->assertSame('news.example.com', $secondaryDomain->domain);
        $this->assertSame('http', $secondaryDomain->protocol);
        $this->assertSame(0, $secondaryDomain->status);
        $this->assertNull($secondaryDomain->verified_at);
        $this->assertFalse($secondaryDomain->ssl_enabled);

        // Deleting secondary domain removes it safely
        $this->actingAs($this->admin)
            ->delete(route('websites.domains.destroy', [$this->website, $secondaryDomain]))
            ->assertRedirect(route('websites.domains.index', $this->website))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('domains', ['id' => $secondaryDomain->id]);
    }

    // -------------------------------------------------------------------------
    // 2. Protocol Selection & Validation
    // -------------------------------------------------------------------------

    public function test_secondary_domain_supports_http_and_https_and_preserves_protocol_on_unrelated_edits(): void
    {
        $this->actingAs($this->admin)
            ->post(route('websites.domains.store', $this->website), [
                'domain' => 'http-alias.example.com',
                'protocol' => 'http',
                'status' => 1,
            ])
            ->assertRedirect(route('websites.domains.index', $this->website));

        $httpDomain = Domain::where('domain', 'http-alias.example.com')->firstOrFail();
        $this->assertSame('http', $httpDomain->protocol);
        $this->assertSame('http://http-alias.example.com', $httpDomain->url);

        // Update status without submitting protocol: existing HTTP protocol must be preserved
        $this->actingAs($this->admin)
            ->put(route('websites.domains.update', [$this->website, $httpDomain]), [
                'domain' => 'http-alias.example.com',
                'status' => 0,
            ])
            ->assertRedirect(route('websites.domains.index', $this->website));

        $httpDomain->refresh();
        $this->assertSame('http', $httpDomain->protocol);
        $this->assertSame(0, $httpDomain->status);

        // Primary domain protocol remains HTTPS untouched
        $primary = Domain::where('domain', 'primary.example.com')->firstOrFail();
        $this->assertSame('https', $primary->protocol);
        $this->assertSame('https', $this->website->fresh()->protocol);

        // Explicitly switch secondary domain protocol to HTTPS
        $this->actingAs($this->admin)
            ->put(route('websites.domains.update', [$this->website, $httpDomain]), [
                'domain' => 'http-alias.example.com',
                'protocol' => 'https',
                'status' => 1,
            ])
            ->assertRedirect(route('websites.domains.index', $this->website));

        $httpDomain->refresh();
        $this->assertSame('https', $httpDomain->protocol);
        $this->assertSame('https://http-alias.example.com', $httpDomain->url);
    }

    public function test_invalid_protocol_values_are_rejected_on_create_and_update(): void
    {
        $secondary = Domain::factory()->create([
            'tenant_id' => $this->website->id,
            'domain' => 'proto-check.example.com',
            'protocol' => Domain::PROTOCOL_HTTP,
            'is_primary' => false,
        ]);

        $this->actingAs($this->admin)
            ->post(route('websites.domains.store', $this->website), [
                'domain' => 'ftp-site.example.com',
                'protocol' => 'ftp',
                'status' => 1,
            ])
            ->assertSessionHasErrors('protocol');

        $this->actingAs($this->admin)
            ->post(route('websites.domains.store', $this->website), [
                'domain' => 'empty-proto.example.com',
                'protocol' => '',
                'status' => 1,
            ])
            ->assertSessionHasErrors('protocol');

        $this->actingAs($this->admin)
            ->put(route('websites.domains.update', [$this->website, $secondary]), [
                'domain' => 'proto-check.example.com',
                'protocol' => 'ws',
                'status' => 1,
            ])
            ->assertSessionHasErrors('protocol');

        $secondary->refresh();
        $this->assertSame('http', $secondary->protocol);
    }

    // -------------------------------------------------------------------------
    // 3. DNS & SSL Verification Workflow
    // -------------------------------------------------------------------------

    public function test_normal_verification_does_not_force_verify_and_handles_missing_dns_records(): void
    {
        $domain = Domain::factory()->create([
            'tenant_id' => $this->website->id,
            'domain' => 'unverified.example.com',
            'protocol' => Domain::PROTOCOL_HTTPS,
            'verified_at' => null,
            'ssl_enabled' => false,
        ]);

        $service = new class extends DomainVerificationService
        {
            protected function hasDnsRecord(string $host, string $type): bool
            {
                return false;
            }
        };
        $this->app->instance(DomainVerificationService::class, $service);

        $response = $this->actingAs($this->admin)
            ->post(route('websites.domains.verify', [$this->website, $domain]));

        $response->assertRedirect(route('websites.domains.index', $this->website));
        $response->assertSessionHas('warning');

        $domain->refresh();
        $this->assertNull($domain->verified_at);
        $this->assertFalse($domain->ssl_enabled);
    }

    public function test_dns_verification_succeeds_for_a_or_cname_and_validates_ssl_independently_of_protocol(): void
    {
        $domain = Domain::factory()->create([
            'tenant_id' => $this->website->id,
            'domain' => 'verified-no-ssl.example.com',
            'protocol' => Domain::PROTOCOL_HTTPS,
            'verified_at' => null,
            'ssl_enabled' => false,
        ]);

        // Case 1: DNS A record exists, but SSL certificate check fails (e.g. expired or missing cert)
        $noSslService = new class extends DomainVerificationService
        {
            protected function hasDnsRecord(string $host, string $type): bool
            {
                return $type === 'A';
            }

            protected function inspectSslCertificate(string $host): array
            {
                return ['valid' => false, 'reason' => 'SSL certificate has expired.'];
            }
        };
        $this->app->instance(DomainVerificationService::class, $noSslService);

        $this->actingAs($this->admin)
            ->post(route('websites.domains.verify', [$this->website, $domain]))
            ->assertRedirect(route('websites.domains.index', $this->website))
            ->assertSessionHas('success');

        $domain->refresh();
        $this->assertNotNull($domain->verified_at);
        // Selecting HTTPS protocol must NOT mark ssl_enabled=true without a valid certificate
        $this->assertFalse($domain->ssl_enabled);

        // Case 2: CNAME record exists and valid SSL certificate is detected
        $validSslService = new class extends DomainVerificationService
        {
            protected function hasDnsRecord(string $host, string $type): bool
            {
                return $type === 'CNAME';
            }

            protected function inspectSslCertificate(string $host): array
            {
                return ['valid' => true, 'reason' => null];
            }
        };
        $this->app->instance(DomainVerificationService::class, $validSslService);

        $this->actingAs($this->admin)
            ->post(route('websites.domains.verify', [$this->website, $domain]))
            ->assertRedirect(route('websites.domains.index', $this->website))
            ->assertSessionHas('success');

        $domain->refresh();
        $this->assertNotNull($domain->verified_at);
        $this->assertTrue($domain->ssl_enabled);
    }

    public function test_dns_lookup_failure_is_handled_gracefully_without_marking_verified(): void
    {
        $domain = Domain::factory()->create([
            'tenant_id' => $this->website->id,
            'domain' => 'dns-error.example.com',
            'verified_at' => now(),
            'ssl_enabled' => true,
        ]);

        $failingService = new class extends DomainVerificationService
        {
            protected function hasDnsRecord(string $host, string $type): bool
            {
                throw new RuntimeException('Resolver timeout with internal secret_token_xyz');
            }
        };
        $this->app->instance(DomainVerificationService::class, $failingService);

        $response = $this->actingAs($this->admin)
            ->post(route('websites.domains.verify', [$this->website, $domain]));

        $response->assertRedirect(route('websites.domains.index', $this->website));
        $response->assertSessionHas('warning');
        $this->assertStringNotContainsString('secret_token_xyz', (string) session('warning'));

        $domain->refresh();
        $this->assertNull($domain->verified_at);
        $this->assertFalse($domain->ssl_enabled);
    }

    // -------------------------------------------------------------------------
    // 4. Active Status Enforcement & Primary/Secondary Resolution
    // -------------------------------------------------------------------------

    public function test_primary_and_secondary_domains_resolve_for_active_website_and_active_domains(): void
    {
        $dbPath = $this->attachTenantSqliteDb($this->website, 'active_resolution');

        try {
            $secondary = Domain::factory()->create([
                'tenant_id' => $this->website->id,
                'domain' => 'secondary.example.com',
                'protocol' => Domain::PROTOCOL_HTTP,
                'is_primary' => false,
                'verified_at' => null,
                'ssl_enabled' => false,
                'status' => 1,
            ]);

            Page::factory()->create([
                'website_id' => $this->website->id,
                'title' => 'Landing',
                'slug' => 'home',
                'is_homepage' => true,
                'status' => 1,
            ]);

            // TenantConnection resolves both primary and secondary domains
            $this->get('http://primary.example.com/site-page/home')
                ->assertOk()
                ->assertSee('Home for Domain Test Site');

            $this->get('http://secondary.example.com/site-page/home')
                ->assertOk()
                ->assertSee('Home for Domain Test Site');

            // Unverified domain must remain unverified after resolution
            $this->assertNull($secondary->fresh()->verified_at);

            // PageApiController resolves both primary and secondary domains
            $this->getJson('/api/v1/pages', ['X-Website-Domain' => 'primary.example.com'])
                ->assertOk()
                ->assertJsonCount(1, 'data');

            $this->getJson('/api/v1/pages', ['X-Website-Domain' => 'secondary.example.com'])
                ->assertOk()
                ->assertJsonCount(1, 'data');

            // InitializeTenancyByDomain resolves secondary domain
            Route::middleware([InitializeTenancyByDomain::class])
                ->get('/_test-secondary-tenancy', fn () => response()->json(['tenant_id' => tenant('id')]));

            $this->getJson('http://secondary.example.com/_test-secondary-tenancy')
                ->assertOk()
                ->assertJsonPath('tenant_id', $this->website->id);

            if (tenancy()->initialized) {
                tenancy()->end();
            }
        } finally {
            DB::purge('tenant');
            File::delete($dbPath);
        }
    }

    public function test_inactive_website_and_inactive_domains_are_rejected_across_all_resolution_paths(): void
    {
        $dbPath = $this->attachTenantSqliteDb($this->website, 'status_enforcement');

        try {
            $secondary = Domain::factory()->create([
                'tenant_id' => $this->website->id,
                'domain' => 'disabled-alias.example.com',
                'is_primary' => false,
                'status' => 0,
            ]);

            Page::factory()->create([
                'website_id' => $this->website->id,
                'slug' => 'home',
                'is_homepage' => true,
                'status' => 1,
            ]);

            Route::middleware([InitializeTenancyByDomain::class])
                ->get('/_test-status-tenancy', fn () => response()->json(['tenant_id' => tenant('id')]));

            // 1. Inactive secondary domain is rejected even when website & primary are active
            $this->get('http://disabled-alias.example.com/site-page/home')->assertNotFound();
            $this->getJson('/api/v1/pages', ['X-Website-Domain' => 'disabled-alias.example.com'])->assertNotFound();
            $this->getJson('http://disabled-alias.example.com/_test-status-tenancy')->assertNotFound();

            // 2. Activate secondary domain, then deactivate the website: BOTH primary & secondary must reject
            $secondary->update(['status' => 1]);
            $this->website->update(['status' => 0]);

            $this->get('http://primary.example.com/site-page/home')->assertNotFound();
            $this->get('http://disabled-alias.example.com/site-page/home')->assertNotFound();

            $this->getJson('/api/v1/pages', ['X-Website-Domain' => 'primary.example.com'])->assertNotFound();
            $this->getJson('/api/v1/pages', ['X-Website-Domain' => 'disabled-alias.example.com'])->assertNotFound();

            $this->getJson('http://primary.example.com/_test-status-tenancy')->assertNotFound();
            $this->getJson('http://disabled-alias.example.com/_test-status-tenancy')->assertNotFound();

            // 3. Unknown domain is rejected
            $this->get('http://nonexistent-host.example.com/site-page/home')->assertNotFound();
            $this->getJson('/api/v1/pages', ['X-Website-Domain' => 'nonexistent-host.example.com'])->assertNotFound();
        } finally {
            if (tenancy()->initialized) {
                tenancy()->end();
            }
            DB::purge('tenant');
            File::delete($dbPath);
        }
    }

    public function test_cross_tenant_domain_cannot_resolve_to_wrong_website(): void
    {
        $otherWebsite = Website::factory()->create([
            'website_name' => 'Other Tenant',
            'domain' => 'other.example.com',
            'status' => 1,
        ]);
        Domain::factory()->create([
            'tenant_id' => $otherWebsite->id,
            'domain' => 'other.example.com',
            'is_primary' => true,
            'status' => 1,
        ]);

        Page::factory()->create(['website_id' => $this->website->id, 'slug' => 'alpha-only', 'status' => 1]);
        Page::factory()->create(['website_id' => $otherWebsite->id, 'slug' => 'beta-only', 'status' => 1]);

        $this->getJson('/api/v1/pages', ['X-Website-Domain' => 'other.example.com'])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'beta-only');

        $this->getJson('/api/v1/pages/alpha-only', ['X-Website-Domain' => 'other.example.com'])
            ->assertNotFound();
    }

    // -------------------------------------------------------------------------
    // 5. Authorization & Cross-Website Security
    // -------------------------------------------------------------------------

    public function test_unauthorized_users_cannot_manage_or_verify_domains(): void
    {
        $domain = Domain::factory()->create([
            'tenant_id' => $this->website->id,
            'domain' => 'secured.example.com',
            'status' => 1,
        ]);

        // Unauthenticated requests
        $this->post(route('websites.domains.store', $this->website), ['domain' => 'unauth.example.com'])
            ->assertRedirect(route('login'));
        $this->put(route('websites.domains.update', [$this->website, $domain]), ['domain' => 'secured.example.com'])
            ->assertRedirect(route('login'));
        $this->patch(route('websites.domains.status', [$this->website, $domain]), ['status' => 0])
            ->assertRedirect(route('login'));
        $this->post(route('websites.domains.verify', [$this->website, $domain]))
            ->assertRedirect(route('login'));
        $this->delete(route('websites.domains.destroy', [$this->website, $domain]))
            ->assertRedirect(route('login'));

        // Policy-denied authenticated user
        Gate::before(fn () => false);

        $this->actingAs($this->admin)
            ->post(route('websites.domains.store', $this->website), [
                'domain' => 'forbidden.example.com',
                'protocol' => 'https',
            ])
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->put(route('websites.domains.update', [$this->website, $domain]), [
                'domain' => 'hacked.example.com',
                'protocol' => 'http',
            ])
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->patch(route('websites.domains.status', [$this->website, $domain]), ['status' => 0])
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->post(route('websites.domains.verify', [$this->website, $domain]))
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->delete(route('websites.domains.destroy', [$this->website, $domain]))
            ->assertForbidden();

        $domain->refresh();
        $this->assertSame('secured.example.com', $domain->domain);
        $this->assertSame(1, $domain->status);
    }

    public function test_force_verify_requires_explicit_authorization(): void
    {
        $domain = Domain::factory()->create([
            'tenant_id' => $this->website->id,
            'domain' => 'force-check.example.com',
            'verified_at' => null,
            'ssl_enabled' => false,
        ]);

        // Allow normal verification, deny forceVerify
        Gate::before(static fn ($user, string $ability): ?bool => $ability === 'forceVerify' ? false : null);

        $this->actingAs($this->admin)
            ->post(route('websites.domains.verify', [$this->website, $domain]), [
                'force_verify' => '1',
            ])
            ->assertForbidden();

        $domain->refresh();
        $this->assertNull($domain->verified_at);
        $this->assertFalse($domain->ssl_enabled);
    }

    public function test_ssl_certificate_validity_window_checks_reject_expired_and_future_certificates(): void
    {
        $service = new DomainVerificationService;
        $now = 1_750_000_000;

        $this->assertTrue($service->isCertificateWithinValidityWindow([
            'validFrom_time_t' => $now - 3600,
            'validTo_time_t' => $now + 3600,
        ], $now));

        $this->assertFalse($service->isCertificateWithinValidityWindow([
            'validFrom_time_t' => $now - 7200,
            'validTo_time_t' => $now - 10,
        ], $now));

        $this->assertFalse($service->isCertificateWithinValidityWindow([
            'validFrom_time_t' => $now + 60,
            'validTo_time_t' => $now + 3600,
        ], $now));

        $this->assertFalse($service->isCertificateWithinValidityWindow([], $now));
    }

    public function test_admin_can_toggle_domain_status_and_filter_global_domains_directory(): void
    {
        $secondary = Domain::factory()->create([
            'tenant_id' => $this->website->id,
            'domain' => 'filter-http.example.com',
            'protocol' => Domain::PROTOCOL_HTTP,
            'verified_at' => now(),
            'status' => 1,
        ]);

        // Quick disable
        $this->actingAs($this->admin)
            ->patch(route('websites.domains.status', [$this->website, $secondary]), ['status' => 0])
            ->assertRedirect(route('websites.domains.index', $this->website))
            ->assertSessionHas('success');

        $this->assertSame(0, $secondary->fresh()->status);

        // Quick activate
        $this->actingAs($this->admin)
            ->patch(route('websites.domains.status', [$this->website, $secondary]), ['status' => 1])
            ->assertRedirect(route('websites.domains.index', $this->website))
            ->assertSessionHas('success');

        $this->assertSame(1, $secondary->fresh()->status);

        // Global directory filtering by protocol and verification status
        $this->actingAs($this->admin)
            ->get(route('domains.index', ['protocol' => 'http', 'status' => 'verified']))
            ->assertOk()
            ->assertSee('filter-http.example.com')
            ->assertDontSee('primary.example.com');
    }

    public function test_cross_website_domain_update_and_verification_return_404(): void
    {
        $otherWebsite = Website::factory()->create(['domain' => 'other-owner.example.com']);
        $otherDomain = Domain::factory()->create([
            'tenant_id' => $otherWebsite->id,
            'domain' => 'other-alias.example.com',
        ]);

        $this->actingAs($this->admin)
            ->put(route('websites.domains.update', [$this->website, $otherDomain]), [
                'domain' => 'hijack.example.com',
                'protocol' => 'https',
            ])
            ->assertNotFound();

        $this->actingAs($this->admin)
            ->patch(route('websites.domains.status', [$this->website, $otherDomain]), [
                'status' => 0,
            ])
            ->assertNotFound();

        $this->actingAs($this->admin)
            ->post(route('websites.domains.verify', [$this->website, $otherDomain]))
            ->assertNotFound();

        $this->assertDatabaseHas('domains', [
            'id' => $otherDomain->id,
            'tenant_id' => $otherWebsite->id,
            'domain' => 'other-alias.example.com',
        ]);
    }
}
