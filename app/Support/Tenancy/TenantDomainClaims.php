<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Contracts\Tenancy\DomainClaimHolderInterface;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @implements DomainClaimHolderInterface<Tenant>
 */
class TenantDomainClaims implements DomainClaimHolderInterface
{
    public function __construct(private readonly WelcomeTenantResolver $welcome) {}

    public function key(): string
    {
        return OwnDomains::$tenantSiteKey;
    }

    /**
     * @return Builder<Tenant>
     */
    public function claims(): Builder
    {
        return Tenant::query();
    }

    /**
     * @return Builder<Tenant>
     */
    public function claimsOfTenant(string $tenantId): Builder
    {
        return Tenant::query()->whereKey($tenantId);
    }

    /**
     * @param  Tenant  $claim
     */
    public function targetOf(Model $claim): ?string
    {
        return $this->welcome->subdomainOf($claim);
    }

    /**
     * @param  Tenant  $claim
     */
    public function tenantIdOf(Model $claim): string
    {
        return (string) $claim->getKey();
    }
}
