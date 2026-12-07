<?php

namespace App\Models;

use App\Services\DomainResolutionService;
use App\Services\PageResolutionService;
use App\Services\PublicSitePayloadService;
use App\Services\StyleResolverService;
use Database\Factories\WebsiteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;
use Stancl\Tenancy\Contracts\Tenant;
use Stancl\Tenancy\Database\Concerns\CentralConnection;
use Stancl\Tenancy\Database\Concerns\HasInternalKeys;
use Stancl\Tenancy\Database\Concerns\TenantRun;

class Website extends Model implements Tenant
{
    /** @use HasFactory<WebsiteFactory> */
    use CentralConnection, HasFactory, HasInternalKeys, TenantRun;

    public const STATUS_ACTIVE = 1;

    public const STATUS_INACTIVE = 0;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'websites';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'customer_id',
        'template_id',
        'website_name',
        'domain',
        'description',
        'notes',
        'status',
        'provider',
        'template_name',
        'provisioning_status',
        'last_provisioning_attempt_at',
        'sync_status',
        'last_synced_at',
        'last_sync_error',
        'last_sync_summary',
        'slug',
    ];

    /**
     * Attributes hidden from serialization so hashed sync credentials never leak.
     *
     * @var list<string>
     */
    protected $hidden = [
        'sync_token_hash',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => 'integer',
            'last_provisioning_attempt_at' => 'datetime',
            'sync_token_created_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'last_sync_summary' => 'array',
        ];
    }

    /**
     * Get the name of the key used for identifying the tenant.
     */
    public function getTenantKeyName(): string
    {
        return 'id';
    }

    /**
     * Get the value of the key used for identifying the tenant.
     */
    public function getTenantKey()
    {
        return $this->getAttribute($this->getTenantKeyName());
    }

    /**
     * Get the customer that owns the website.
     *
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    /**
     * Get the template assigned to this website.
     *
     * @return BelongsTo<Template, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class, 'template_id');
    }

    /**
     * Get all domains mapped to this website.
     *
     * @return HasMany<Domain, $this>
     */
    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class, 'tenant_id');
    }

    /**
     * Get the primary domain for this website.
     *
     * @return HasOne<Domain, $this>
     */
    public function primaryDomain(): HasOne
    {
        return $this->hasOne(Domain::class, 'tenant_id')->where('is_primary', true);
    }

    /**
     * Get all pages under this website.
     *
     * @return HasMany<Page, $this>
     */
    public function pages(): HasMany
    {
        return $this->hasMany(Page::class, 'website_id');
    }

    /**
     * Get all media files uploaded for this website.
     *
     * @return HasMany<Media, $this>
     */
    public function media(): HasMany
    {
        return $this->hasMany(Media::class, 'website_id');
    }

    /**
     * Get all key-value settings for this website.
     *
     * @return HasMany<Setting, $this>
     */
    public function settings(): HasMany
    {
        return $this->hasMany(Setting::class, 'website_id');
    }

    /**
     * Get all metadata records associated with this website.
     *
     * @return HasMany<Metadata, $this>
     */
    public function metadata(): HasMany
    {
        return $this->hasMany(Metadata::class, 'website_id');
    }

    /**
     * Get the theme configuration settings for this website.
     *
     * @return HasMany<WebsiteThemeSetting, $this>
     */
    public function themeSettings(): HasMany
    {
        return $this->hasMany(WebsiteThemeSetting::class, 'website_id');
    }

    /**
     * Get the themes configured for this website.
     *
     * @return BelongsToMany<Theme, $this>
     */
    public function themes(): BelongsToMany
    {
        return $this->belongsToMany(Theme::class, 'website_theme_settings', 'website_id', 'theme_id')
            ->withPivot(['setting_key', 'setting_value'])
            ->withTimestamps();
    }

    /**
     * Get the tenant database connection associated with this website.
     *
     * @return HasOne<WebsiteDatabaseConnection, $this>
     */
    public function databaseConnection(): HasOne
    {
        return $this->hasOne(WebsiteDatabaseConnection::class, 'website_id');
    }

    /**
     * Check if the tenant database is provisioned.
     */
    public function isProvisioned(): bool
    {
        return $this->provisioning_status === 'provisioned';
    }

    /**
     * Check if tenant database provisioning failed.
     */
    public function isProvisioningFailed(): bool
    {
        return $this->provisioning_status === 'failed';
    }

    /**
     * Check if tenant database provisioning is currently underway.
     */
    public function isProvisioning(): bool
    {
        return $this->provisioning_status === 'provisioning';
    }

    /**
     * Check if tenant database provisioning is pending.
     */
    public function isProvisioningPending(): bool
    {
        return $this->provisioning_status === 'pending';
    }

    /**
     * Retrieve the last recorded provisioning error, if any.
     */
    public function getProvisioningError(): ?string
    {
        return Setting::on($this->getConnectionName())
            ->where('website_id', $this->id)
            ->where('setting_key', 'provisioning_error')
            ->value('setting_value');
    }

    /**
     * Store or clear the provisioning error for this website.
     */
    public function setProvisioningError(?string $error): void
    {
        $query = Setting::on($this->getConnectionName())
            ->where('website_id', $this->id)
            ->where('setting_key', 'provisioning_error');

        if ($error === null || $error === '') {
            $query->delete();
        } else {
            Setting::on($this->getConnectionName())->updateOrCreate(
                ['website_id' => $this->id, 'setting_key' => 'provisioning_error'],
                [
                    'setting_value' => $error,
                    'type' => 'string',
                    'group' => 'internal',
                    'is_public' => false,
                ]
            );
        }
    }

    /**
     * Provide alias attribute 'name' for backwards compatibility.
     */
    public function getNameAttribute(): string
    {
        return (string) $this->website_name;
    }

    /**
     * Resolve the saved protocol from the website's primary domain, defaulting to HTTPS.
     */
    public function getProtocolAttribute(): string
    {
        $primary = $this->resolvePrimaryDomainRecord();

        return $primary ? $primary->resolvedProtocol() : Domain::PROTOCOL_HTTPS;
    }

    /**
     * Build a full URL for this website using the saved protocol.
     */
    public function buildUrl(string $path = ''): string
    {
        $baseUrl = $this->protocol.'://'.$this->domain;
        $trimmedPath = ltrim($path, '/');

        return $trimmedPath !== '' ? $baseUrl.'/'.$trimmedPath : $baseUrl;
    }

    /**
     * Get the base URL attribute for this website.
     */
    public function getUrlAttribute(): string
    {
        return $this->buildUrl();
    }

    /**
     * Retrieve the primary domain record without triggering duplicate queries when already loaded.
     */
    protected function resolvePrimaryDomainRecord(): ?Domain
    {
        if ($this->relationLoaded('primaryDomain')) {
            $primary = $this->getRelation('primaryDomain');

            return $primary instanceof Domain ? $primary : null;
        }

        if ($this->relationLoaded('domains')) {
            $primary = $this->getRelation('domains')->firstWhere('is_primary', true);

            return $primary instanceof Domain ? $primary : null;
        }

        return $this->primaryDomain()->first();
    }

    /**
     * Provide backwards-compatible accessor for template_name.
     */
    /**
     * Staging property for legacy template assignment.
     */
    protected ?string $pendingTemplateName = null;

    /**
     * Get a specific theme setting value for this website.
     */
    public function getThemeSetting(string $key, ?string $default = null): ?string
    {
        return $this->themeSettings->firstWhere('setting_key', $key)?->setting_value ?? $default;
    }

    /**
     * Get all theme settings as an associative key => value array.
     *
     * @return array<string, string|null>
     */
    public function getThemeSettingsMap(): array
    {
        return $this->themeSettings->pluck('setting_value', 'setting_key')->toArray();
    }

    /**
     * Get the active theme for this website.
     */
    public function activeTheme(): ?Theme
    {
        $activeSetting = $this->themeSettings->firstWhere('setting_key', 'active_theme');

        if ($activeSetting && $activeSetting->theme) {
            return $activeSetting->theme;
        }

        return $this->themes->first() ?? Theme::where('status', 1)->first();
    }

    /**
     * Provide backwards-compatible accessor for template_name.
     */
    public function getTemplateNameAttribute(): string
    {
        return $this->template?->template_name ?? $this->themes->first()?->theme_name ?? 'Standard Theme';
    }

    /**
     * Backwards-compatible mutator for legacy template_name assignment.
     */
    public function setTemplateNameAttribute(mixed $value): void
    {
        $this->pendingTemplateName = $value ? (string) $value : null;
    }

    /**
     * The "booted" method of the model.
     */
    protected static function booted(): void
    {
        static::saved(function (self $website): void {
            if ($website->pendingTemplateName !== null) {
                $theme = Theme::firstOrCreate(
                    ['theme_name' => $website->pendingTemplateName],
                    [
                        'slug' => Str::slug($website->pendingTemplateName),
                        'status' => 1,
                    ]
                );

                WebsiteThemeSetting::updateOrCreate(
                    ['website_id' => $website->id, 'setting_key' => 'active_theme'],
                    [
                        'theme_id' => $theme->id,
                        'setting_value' => 'active',
                    ]
                );

                $website->pendingTemplateName = null;
                $website->unsetRelation('themes');
            }

            app(StyleResolverService::class)->clearWebsiteCache((int) $website->id);
            app(DomainResolutionService::class)->clearWebsiteDomainsCache($website);
            app(PageResolutionService::class)->invalidateWebsitePageCache((int) $website->id);
            app(PublicSitePayloadService::class)->invalidateWebsiteCache((int) $website->id);
        });

        static::deleted(function (self $website): void {
            app(StyleResolverService::class)->clearWebsiteCache((int) $website->id);
            app(DomainResolutionService::class)->clearWebsiteDomainsCache($website);
            app(PageResolutionService::class)->invalidateWebsitePageCache((int) $website->id);
            app(PublicSitePayloadService::class)->invalidateWebsiteCache((int) $website->id);
        });
    }
}
