<?php

declare(strict_types=1);

namespace App\Actions\Tenancy;

use App\Models\Tenant;
use App\Support\Tenancy\OwnDomains;
use App\Support\Tenancy\TenantDomainClaims;
use App\Support\Tenancy\WelcomeTenantResolver;
use Illuminate\Validation\ValidationException;
use Throwable;

class VerifyTenantDomainAction
{
    public function __construct(
        private readonly WelcomeTenantResolver $welcome,
        private readonly TenantDomainClaims $claims,
        private readonly VerifyDomainClaimAction $verifyClaim,
    ) {}

    /**
     * @throws ValidationException
     * @throws Throwable
     */
    public function execute(Tenant $tenant): Tenant
    {
        $this->verifyClaim->execute($this->claims, $tenant, $this->welcome->subdomainOf($tenant), OwnDomains::$tenantSiteKey);

        return $tenant;
    }
}
