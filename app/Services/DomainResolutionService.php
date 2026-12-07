<?php

namespace App\Services;

use App\Models\Domain;
use App\Models\Website;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

class DomainResolutionService
{
    /**
     * Get the normalized list of central application hostnames.
     *
     * @return array<int, string>
     */
    public function centralDomains(): array
    {
        $hosts = [];

        foreach ((array) config('tenancy.central_domains', []) as $host) {
            $normalized = $this->normalizeHost((string) $host);
            if ($normalized !== '') {
                $hosts[] = $normalized;
            }
        }

        $appUrlHost = parse_url((string) config('app.url', ''), PHP_URL_HOST);
        if (is_string($appUrlHost) && $appUrlHost !== '') {
            $normalizedAppHost = $this->normalizeHost($appUrlHost);
            if ($normalizedAppHost !== '') {
                $hosts[] = $normalizedAppHost;
            }
        }

        return array_values(array_unique($hosts));
    }

    /**
     * Determine whether the provided hostname belongs to the central application.
     */
    public function isCentralHost(?string $host): bool
    {
        $normalized = $this->normalizeHost($host);

        if ($normalized === '') {
            return false;
        }

        return in_array($normalized, $this->centralDomains(), true);
    }

    /**
     * Normalize an incoming host header or domain parameter.
     */
    public function normalizeHost(?string $host): string
    {
        $value = trim((string) $host);
        if ($value === '') {
            return '';
        }

        $value = (string) preg_replace('#^https?://#i', '', $value);
        $value = explode('/', $value)[0];
        $value = explode(':', $value)[0];

        return strtolower(trim($value));
    }

    /**
     * Resolve an active domain record belonging to an active website.
     */
    public function resolveActiveDomain(?string $host): ?Domain
    {
        $normalizedHost = $this->normalizeHost($host);
        if ($normalizedHost === '') {
            return null;
        }

        $requireVerified = (bool) config('tenancy.require_verified_domain', false);
        $cacheKey = $this->domainCacheKey($normalizedHost, $requireVerified);
        $cached = Cache::get($cacheKey);

        if ($cached instanceof Domain) {
            return $cached;
        }

        $query = Domain::query()
            ->where('domain', $normalizedHost)
            ->where('status', Domain::STATUS_ACTIVE)
            ->whereHas('website', function (Builder $query): void {
                $query->where('status', Website::STATUS_ACTIVE);
            })
            ->with('website');

        if ($requireVerified) {
            $query->whereNotNull('verified_at');
        }

        $domain = $query->first();

        if ($domain instanceof Domain) {
            Cache::put($cacheKey, $domain, now()->addMinutes(5));
        }

        return $domain;
    }

    /**
     * Resolve an active website by an active primary or secondary domain.
     */
    public function resolveActiveWebsite(?string $host): ?Website
    {
        $domain = $this->resolveActiveDomain($host);

        if (! $domain instanceof Domain || ! $domain->website instanceof Website) {
            return null;
        }

        if ((int) $domain->tenant_id !== (int) $domain->website->id) {
            return null;
        }

        return $domain->website;
    }

    /**
     * Clear cached domain lookup entries for a hostname.
     */
    public function clearDomainCache(?string $host): void
    {
        $normalizedHost = $this->normalizeHost($host);
        if ($normalizedHost === '') {
            return;
        }

        Cache::forget($this->domainCacheKey($normalizedHost, false));
        Cache::forget($this->domainCacheKey($normalizedHost, true));
    }

    /**
     * Clear cached domain lookup entries for all domains mapped to a website.
     */
    public function clearWebsiteDomainsCache(Website $website): void
    {
        $domains = Domain::query()
            ->where('tenant_id', $website->id)
            ->pluck('domain');

        foreach ($domains as $domainName) {
            $this->clearDomainCache((string) $domainName);
        }
    }

    /**
     * Build the cache key for a normalized hostname and verification mode.
     */
    protected function domainCacheKey(string $normalizedHost, bool $requireVerified): string
    {
        return 'domain_resolution_'.($requireVerified ? 'v1_' : 'v0_').md5($normalizedHost);
    }
}
