<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\Page;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WebsiteProtocolTest extends TestCase
{
    use RefreshDatabase;

    public function test_domains_table_has_protocol_column_defaulting_to_https(): void
    {
        $this->assertTrue(Schema::hasColumn('domains', 'protocol'));

        $website = Website::factory()->create(['domain' => 'defaultproto.test']);
        $domain = Domain::create([
            'tenant_id' => $website->id,
            'domain' => 'defaultproto.test',
            'is_primary' => true,
        ]);

        $domain->refresh();

        $this->assertSame('https', $domain->protocol);
    }

    public function test_website_create_form_displays_protocol_field_with_https_default(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('websites.create'));

        $response->assertOk();
        $response->assertSee('name="protocol"', false);
        $response->assertSee('<option value="https" selected>', false);
        $response->assertSee('<option value="http" >', false);
    }

    public function test_creating_website_defaults_primary_domain_protocol_to_https(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('websites.store'), [
            'website_name' => 'Default HTTPS Site',
            'domain' => 'defaultsite.example.com',
            'provider' => 'cloud',
        ]);

        $response->assertRedirect(route('websites.index'));

        $website = Website::where('domain', 'defaultsite.example.com')->firstOrFail();

        $this->assertDatabaseHas('domains', [
            'tenant_id' => $website->id,
            'domain' => 'defaultsite.example.com',
            'protocol' => 'https',
            'is_primary' => true,
            'ssl_enabled' => false,
        ]);
        $this->assertSame('https', $website->protocol);
        $this->assertSame('https://defaultsite.example.com', $website->url);
    }

    public function test_creating_website_with_http_saves_http_and_strips_scheme_from_domain(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('websites.store'), [
            'website_name' => 'Legacy HTTP Site',
            'domain' => 'https://Example.COM/',
            'protocol' => 'http',
            'provider' => 'aws',
        ]);

        $response->assertRedirect(route('websites.index'));

        $website = Website::where('domain', 'example.com')->firstOrFail();

        $this->assertDatabaseHas('websites', [
            'id' => $website->id,
            'domain' => 'example.com',
        ]);
        $this->assertDatabaseHas('domains', [
            'tenant_id' => $website->id,
            'domain' => 'example.com',
            'protocol' => 'http',
            'is_primary' => true,
            'ssl_enabled' => false,
        ]);
        $this->assertSame('http', $website->protocol);
        $this->assertSame('http://example.com', $website->url);
    }

    public function test_website_store_and_update_validate_protocol(): void
    {
        $user = User::factory()->create();
        $website = Website::factory()->create(['domain' => 'valid.example.com']);
        Domain::factory()->create([
            'tenant_id' => $website->id,
            'domain' => 'valid.example.com',
            'protocol' => 'https',
            'is_primary' => true,
        ]);

        $this->actingAs($user)->post(route('websites.store'), [
            'website_name' => 'Invalid Protocol Site',
            'domain' => 'invalidproto.example.com',
            'protocol' => 'ftp',
            'provider' => 'cloud',
        ])->assertSessionHasErrors(['protocol']);

        $this->actingAs($user)->put(route('websites.update', $website), [
            'website_name' => $website->website_name,
            'domain' => $website->domain,
            'protocol' => 'invalid',
            'provider' => $website->provider,
        ])->assertSessionHasErrors(['protocol']);
    }

    public function test_website_edit_form_displays_saved_protocol(): void
    {
        $user = User::factory()->create();
        $website = Website::factory()->create(['domain' => 'httpedit.example.com']);
        Domain::factory()->create([
            'tenant_id' => $website->id,
            'domain' => 'httpedit.example.com',
            'protocol' => 'http',
            'is_primary' => true,
        ]);

        $response = $this->actingAs($user)->get(route('websites.edit', $website));

        $response->assertOk();
        $response->assertSee('name="protocol"', false);
        $response->assertSee('<option value="http" selected>', false);
    }

    public function test_updating_website_protocol_updates_primary_domain_and_preserves_existing_domains_and_ssl(): void
    {
        $user = User::factory()->create();
        $website = Website::factory()->create([
            'website_name' => 'Synced Site',
            'domain' => 'synced.example.com',
            'provider' => 'cloud',
        ]);

        $verifiedAt = now()->subDay()->startOfSecond();

        $primaryDomain = Domain::factory()->create([
            'tenant_id' => $website->id,
            'domain' => 'synced.example.com',
            'protocol' => 'https',
            'is_primary' => true,
            'ssl_enabled' => true,
            'verified_at' => $verifiedAt,
            'status' => 1,
        ]);

        $aliasDomain = Domain::factory()->create([
            'tenant_id' => $website->id,
            'domain' => 'alias.example.com',
            'protocol' => 'https',
            'is_primary' => false,
            'ssl_enabled' => true,
            'verified_at' => $verifiedAt,
            'status' => 1,
        ]);

        $response = $this->actingAs($user)->put(route('websites.update', $website), [
            'website_name' => 'Synced Site Updated',
            'domain' => 'http://synced.example.com/',
            'protocol' => 'http',
            'provider' => 'cloud',
        ]);

        $response->assertRedirect(route('websites.show', $website));

        $this->assertSame(2, $website->domains()->count());

        $primaryDomain->refresh();
        $aliasDomain->refresh();

        $this->assertSame('http', $primaryDomain->protocol);
        $this->assertTrue($primaryDomain->is_primary);
        $this->assertTrue($primaryDomain->ssl_enabled);
        $this->assertEquals($verifiedAt, $primaryDomain->verified_at);

        // Alias domain remains untouched
        $this->assertSame('https', $aliasDomain->protocol);
        $this->assertFalse($aliasDomain->is_primary);
        $this->assertTrue($aliasDomain->ssl_enabled);
    }

    public function test_updating_website_domain_to_existing_alias_promotes_it_without_duplication(): void
    {
        $user = User::factory()->create();
        $website = Website::factory()->create(['domain' => 'old.example.com']);

        $oldPrimary = Domain::factory()->create([
            'tenant_id' => $website->id,
            'domain' => 'old.example.com',
            'protocol' => 'https',
            'is_primary' => true,
            'ssl_enabled' => true,
        ]);

        $alias = Domain::factory()->create([
            'tenant_id' => $website->id,
            'domain' => 'new.example.com',
            'protocol' => 'https',
            'is_primary' => false,
            'ssl_enabled' => true,
        ]);

        $this->actingAs($user)->put(route('websites.update', $website), [
            'website_name' => $website->website_name,
            'domain' => 'new.example.com',
            'protocol' => 'http',
            'provider' => $website->provider,
        ])->assertRedirect(route('websites.show', $website));

        $this->assertSame(2, $website->domains()->count());

        $oldPrimary->refresh();
        $alias->refresh();

        $this->assertFalse($oldPrimary->is_primary);
        $this->assertTrue($alias->is_primary);
        $this->assertSame('http', $alias->protocol);
        $this->assertTrue($alias->ssl_enabled);
    }

    public function test_updating_website_rejects_domain_owned_by_another_website(): void
    {
        $user = User::factory()->create();
        $otherWebsite = Website::factory()->create(['domain' => 'other-main.example.com']);
        Domain::factory()->create([
            'tenant_id' => $otherWebsite->id,
            'domain' => 'other-alias.example.com',
            'is_primary' => false,
        ]);

        $website = Website::factory()->create(['domain' => 'mine.example.com']);
        Domain::factory()->create([
            'tenant_id' => $website->id,
            'domain' => 'mine.example.com',
            'is_primary' => true,
        ]);

        $this->actingAs($user)->put(route('websites.update', $website), [
            'website_name' => $website->website_name,
            'domain' => 'other-alias.example.com',
            'protocol' => 'https',
            'provider' => $website->provider,
        ])->assertSessionHasErrors(['domain']);
    }

    public function test_website_previews_and_url_displays_use_saved_protocol(): void
    {
        $user = User::factory()->create();
        $httpWebsite = Website::factory()->create([
            'website_name' => 'HTTP Preview Site',
            'domain' => 'httppreview.example.com',
        ]);
        Domain::factory()->create([
            'tenant_id' => $httpWebsite->id,
            'domain' => 'httppreview.example.com',
            'protocol' => 'http',
            'is_primary' => true,
        ]);

        $page = Page::factory()->create([
            'website_id' => $httpWebsite->id,
            'title' => 'Pricing',
            'slug' => 'pricing',
        ]);

        // Websites index uses http://
        $indexResponse = $this->actingAs($user)->get(route('websites.index'));
        $indexResponse->assertOk();
        $indexResponse->assertSee('href="http://httppreview.example.com"', false);
        $indexResponse->assertDontSee('href="https://httppreview.example.com"', false);

        // Website show and header Visit Site use http://
        $showResponse = $this->actingAs($user)->get(route('websites.show', $httpWebsite));
        $showResponse->assertOk();
        $showResponse->assertSee('href="http://httppreview.example.com"', false);
        $showResponse->assertDontSee('href="https://httppreview.example.com"', false);

        // Website SEO canonical defaults and SERP preview use http://
        $seoResponse = $this->actingAs($user)->get(route('websites.seo.index', [
            'website' => $httpWebsite,
            'page_id' => $page->id,
        ]));
        $seoResponse->assertOk();
        $seoResponse->assertSee('http://httppreview.example.com', false);
        $seoResponse->assertSee('http://httppreview.example.com/pricing', false);
        $seoResponse->assertDontSee('https://httppreview.example.com', false);
    }
}
