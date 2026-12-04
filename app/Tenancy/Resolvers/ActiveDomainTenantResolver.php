<?php

declare(strict_types=1);

namespace App\Tenancy\Resolvers;

use App\Models\Website;
use App\Services\DomainResolutionService;
use Stancl\Tenancy\Contracts\Tenant;
use Stancl\Tenancy\Exceptions\TenantCouldNotBeIdentifiedOnDomainException;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;

class ActiveDomainTenantResolver extends DomainTenantResolver
{
    public function resolveWithoutCache(...$args): Tenant
    {
        $rawDomain = (string) ($args[0] ?? '');
        $resolution = app(DomainResolutionService::class);
        $normalized = $resolution->normalizeHost($rawDomain);

        /** @var Website|null $tenant */
        $tenant = $resolution->resolveActiveWebsite($normalized);

        if ($tenant instanceof Website) {
            $tenant->load('domains');
            $this->setCurrentDomain($tenant, $normalized);

            return $tenant;
        }

        throw new TenantCouldNotBeIdentifiedOnDomainException($rawDomain);
    }
}
