<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Contracts\Tenancy\TenantSiteSourceInterface;
use App\DTOs\Tenancy\TenantSiteData;
use App\Models\Tenant;

class TenantSiteSources
{
    /**
     * @param  iterable<TenantSiteSourceInterface>  $sources
     */
    public function __construct(private readonly iterable $sources = []) {}

    /**
     * @return list<TenantSiteData>
     */
    public function sites(Tenant $tenant): array
    {
        $sites = [];

        foreach ($this->sources as $source) {
            $sites = [...$sites, ...$source->sites($tenant)];
        }

        usort($sites, static fn (TenantSiteData $first, TenantSiteData $second): int => $first->key <=> $second->key);

        return $sites;
    }

    public function claimsDomain(string $domain, string $claimantTenantId, string $claimantSiteKey): bool
    {
        foreach ($this->sources as $source) {
            if ($source->claimsDomain($domain, $claimantTenantId, $claimantSiteKey)) {
                return true;
            }
        }

        return false;
    }
}
