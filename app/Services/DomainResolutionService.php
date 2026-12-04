<?php

namespace App\Services;

use App\Models\Domain;
use App\Models\Website;
use Illuminate\Database\Eloquent\Builder;

class DomainResolutionService
{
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

        return Domain::query()
            ->where('domain', $normalizedHost)
            ->where('status', 1)
            ->whereHas('website', function (Builder $query): void {
                $query->where('status', 1);
            })
            ->with('website')
            ->first();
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
}
