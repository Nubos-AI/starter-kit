<?php

declare(strict_types=1);

namespace App\Contracts\Tenancy;

use Temporal\Activity\ActivityInterface;
use Temporal\Activity\ActivityMethod;

#[ActivityInterface(prefix: 'tenancy.')]
interface DomainClaimRechecksActivityInterface
{
    /**
     * @return array{started: int, holder_key: string|null, last_claim_id: string|null}
     */
    #[ActivityMethod(name: 'startDomainClaimRechecks')]
    public function startRechecks(?string $holderKey, ?string $afterClaimId, int $limit): array;
}
