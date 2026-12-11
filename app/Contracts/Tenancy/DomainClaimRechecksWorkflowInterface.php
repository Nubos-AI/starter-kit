<?php

declare(strict_types=1);

namespace App\Contracts\Tenancy;

use Generator;
use Temporal\Workflow\WorkflowInterface;
use Temporal\Workflow\WorkflowMethod;

#[WorkflowInterface]
interface DomainClaimRechecksWorkflowInterface
{
    #[WorkflowMethod(name: 'DomainClaimRechecksWorkflow')]
    public function run(?string $holderKey = null, ?string $afterClaimId = null, int $startedRechecks = 0): Generator;
}
