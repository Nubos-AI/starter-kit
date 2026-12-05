<?php

declare(strict_types=1);

namespace App\Activities\Tenancy;

use App\Actions\Tenancy\RecheckDomainClaimAction;
use App\Contracts\Tenancy\DomainClaimRecheckActivityInterface;
use App\Enums\Tenancy\DomainClaimRecheckOutcome;
use App\Support\Temporal\ProcessStepRunner;
use App\Support\Tenancy\TenantBinder;
use Throwable;

class DomainClaimRecheckActivity implements DomainClaimRecheckActivityInterface
{
    public function __construct(
        private readonly ProcessStepRunner $steps,
        private readonly TenantBinder $tenants,
        private readonly RecheckDomainClaimAction $recheck,
    ) {}

    /**
     * @throws Throwable
     */
    public function recheck(string $holderKey, string $tenantId, string $claimId): string
    {
        return $this->steps->run(
            'tenancy.recheck-domain-claim',
            ['holder' => $holderKey, 'tenant_id' => $tenantId, 'claim_id' => $claimId],
            fn (): string => $this->tenants->runIfKnown($tenantId, fn (): string => $this->recheck->execute($holderKey, $tenantId, $claimId)->value) ?? DomainClaimRecheckOutcome::Skipped->value,
        );
    }
}
