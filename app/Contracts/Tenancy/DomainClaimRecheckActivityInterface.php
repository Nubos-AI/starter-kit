<?php

declare(strict_types=1);

namespace App\Contracts\Tenancy;

use Temporal\Activity\ActivityInterface;
use Temporal\Activity\ActivityMethod;

#[ActivityInterface(prefix: 'tenancy.')]
interface DomainClaimRecheckActivityInterface
{
    #[ActivityMethod(name: 'recheckDomainClaim')]
    public function recheck(string $holderKey, string $tenantId, string $claimId): string;
}
