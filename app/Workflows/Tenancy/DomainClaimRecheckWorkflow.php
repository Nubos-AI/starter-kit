<?php

declare(strict_types=1);

namespace App\Workflows\Tenancy;

use App\Contracts\Tenancy\DomainClaimRecheckActivityInterface;
use App\Contracts\Tenancy\DomainClaimRecheckWorkflowInterface;
use App\Traits\Temporal\RunsProcessSteps;
use Generator;
use Temporal\Workflow;
use Throwable;

class DomainClaimRecheckWorkflow implements DomainClaimRecheckWorkflowInterface
{
    use RunsProcessSteps;

    public function run(string $holderKey, string $tenantId, string $claimId): Generator
    {
        $context = ['holder' => $holderKey, 'tenant_id' => $tenantId, 'claim_id' => $claimId];

        try {
            $outcome = yield $this->processSteps(DomainClaimRecheckActivityInterface::class, (int) config('tenancy.domains.recheck_step_timeout_seconds'))
                ->recheck($holderKey, $tenantId, $claimId);
        } catch (Throwable $failure) {
            Workflow::getLogger()->error('Own domain recheck failed.', [...$this->processLogContext($context), 'error' => $this->failureMessage($failure)]);

            throw $failure;
        }

        Workflow::getLogger()->info('Own domain recheck finished.', [...$this->processLogContext($context), 'outcome' => is_string($outcome) ? $outcome : null]);
    }
}
