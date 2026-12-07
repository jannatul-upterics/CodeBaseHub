<?php

namespace App\Models;

use App\Services\DomainResolutionService;
use Database\Factories\DomainFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Contracts\Domain as DomainContract;
use Stancl\Tenancy\Database\Concerns\CentralConnection;
use Stancl\Tenancy\Database\Concerns\ConvertsDomainsToLowercase;

class Domain extends Model implements DomainContract
{
    /** @use HasFactory<DomainFactory> */
    use CentralConnection, ConvertsDomainsToLowercase, HasFactory;

    public const STATUS_ACTIVE = 1;

    public const STATUS_INACTIVE = 0;

    public const PROTOCOL_HTTP = 'http';

    public const PROTOCOL_HTTPS = 'https';

    /**
     * Supported protocols for domain URLs.
     *
     * @var list<string>
     */
    public const PROTOCOLS = [
        self::PROTOCOL_HTTP,
        self::PROTOCOL_HTTPS,
    ];

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'domains';

    /**
     * The model's default attribute values.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'protocol' => self::PROTOCOL_HTTPS,
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'domain',
        'protocol',
        'verified_at',
        'is_primary',
        'ssl_enabled',
        'status',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
            'is_primary' => 'boolean',
            'ssl_enabled' => 'boolean',
            'status' => 'integer',
        ];
    }

    /**
     * Get the website that owns the domain.
     *
     * @return BelongsTo<Website, $this>
     */
    /**
     * New tenancy relationship – the website acting as the tenant.
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Website::class, 'tenant_id');
    }

    /**
     * Get the website that owns the domain.
     *
     * @return BelongsTo<Website, $this>
     */
    public function website(): BelongsTo
    {
        return $this->tenant();
    }

    /**
     * Resolve the normalized protocol for this domain, defaulting to HTTPS.
     */
    public function resolvedProtocol(): string
    {
        $protocol = strtolower(trim((string) $this->protocol));

        return in_array($protocol, self::PROTOCOLS, true) ? $protocol : self::PROTOCOL_HTTPS;
    }

    /**
     * Build a full URL for this domain using its configured protocol.
     */
    public function buildUrl(string $path = ''): string
    {
        $baseUrl = $this->resolvedProtocol().'://'.$this->domain;
        $trimmedPath = ltrim($path, '/');

        return $trimmedPath !== '' ? $baseUrl.'/'.$trimmedPath : $baseUrl;
    }

    /**
     * Get the base URL attribute for this domain.
     */
    public function getUrlAttribute(): string
    {
        return $this->buildUrl();
    }

    /**
     * Automatically invalidate cached domain resolution entries on domain changes.
     */
    protected static function booted(): void
    {
        static::saved(function (self $domain): void {
            $resolver = app(DomainResolutionService::class);
            $resolver->clearDomainCache($domain->domain);
            $original = $domain->getOriginal('domain');
            if ($original && $original !== $domain->domain) {
                $resolver->clearDomainCache((string) $original);
            }
        });

        static::deleted(function (self $domain): void {
            app(DomainResolutionService::class)->clearDomainCache($domain->domain);
        });
    }
}
