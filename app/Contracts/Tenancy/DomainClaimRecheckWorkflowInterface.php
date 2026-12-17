<?php

declare(strict_types=1);

namespace App\Contracts\Tenancy;

use Generator;
use Temporal\Workflow\WorkflowInterface;
use Temporal\Workflow\WorkflowMethod;

#[WorkflowInterface]
interface DomainClaimRecheckWorkflowInterface
{
    #[WorkflowMethod(name: 'DomainClaimRecheckWorkflow')]
    public function run(string $holderKey, string $tenantId, string $claimId): Generator;
}
