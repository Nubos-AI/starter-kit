<?php

declare(strict_types=1);

namespace App\Activities\Tenancy;

use App\Contracts\Tenancy\DomainClaimRechecksActivityInterface;
use App\Support\Temporal\ProcessStepRunner;
use App\Support\Tenancy\DomainClaimRechecks;
use Throwable;

class DomainClaimRechecksActivity implements DomainClaimRechecksActivityInterface
{
    public function __construct(
        private readonly ProcessStepRunner $steps,
        private readonly DomainClaimRechecks $rechecks,
    ) {}

    /**
     * @throws Throwable
     */
    public function startRechecks(?string $holderKey, ?string $afterClaimId, int $limit): array
    {
        return $this->steps->run(
            'tenancy.start-domain-claim-rechecks',
            ['holder' => $holderKey, 'after_claim_id' => $afterClaimId],
            fn (): array => $this->rechecks->start($holderKey, $afterClaimId, $limit),
        );
    }
}
