<?php

declare(strict_types=1);

namespace App\Contracts\Tenancy;

use App\DTOs\Tenancy\TenantSiteData;
use App\Models\Tenant;

interface TenantSiteSourceInterface
{
    /**
     * @return list<TenantSiteData>
     */
    public function sites(Tenant $tenant): array;

    public function claimsDomain(string $domain, string $claimantTenantId, string $claimantSiteKey): bool;
}
