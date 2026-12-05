<?php

declare(strict_types=1);

namespace App\Workflows\Tenancy;

use App\Contracts\Tenancy\DomainClaimRechecksActivityInterface;
use App\Contracts\Tenancy\DomainClaimRechecksWorkflowInterface;
use App\Traits\Temporal\RunsProcessSteps;
use Generator;
use Temporal\Workflow;
use Throwable;

class DomainClaimRechecksWorkflow implements DomainClaimRechecksWorkflowInterface
{
    use RunsProcessSteps;

    public function run(?string $holderKey = null, ?string $afterClaimId = null, int $startedRechecks = 0): Generator
    {
        $context = ['holder' => $holderKey, 'after_claim_id' => $afterClaimId];

        try {
            $page = yield $this->processSteps(DomainClaimRechecksActivityInterface::class, (int) config('tenancy.domains.recheck_step_timeout_seconds'))
                ->startRechecks($holderKey, $afterClaimId, (int) config('tenancy.domains.recheck_page_size'));
        } catch (Throwable $failure) {
            Workflow::getLogger()->error('Own domain recheck run failed.', [...$this->processLogContext($context), 'error' => $this->failureMessage($failure)]);

            throw $failure;
        }

        $started = $startedRechecks + (is_array($page) ? (int) ($page['started'] ?? 0) : 0);
        $nextHolder = is_array($page) && is_string($page['holder_key'] ?? null) ? $page['holder_key'] : null;
        $nextClaim = is_array($page) && is_string($page['last_claim_id'] ?? null) ? $page['last_claim_id'] : null;

        if ($nextHolder !== null) {
            return yield Workflow::newContinueAsNewStub(DomainClaimRechecksWorkflowInterface::class)->run($nextHolder, $nextClaim, $started);
        }

        Workflow::getLogger()->info('Own domain recheck run finished.', $this->processLogContext(['started_rechecks' => $started]));
    }
}
