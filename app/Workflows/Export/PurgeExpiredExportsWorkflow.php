<?php

declare(strict_types=1);

namespace App\Workflows\Export;

use App\Contracts\Export\PurgeExpiredExportsActivityInterface;
use App\Contracts\Export\PurgeExpiredExportsWorkflowInterface;
use Carbon\CarbonInterval;
use Generator;
use Keepsuit\LaravelTemporal\Facade\Temporal;
use Temporal\Common\RetryOptions;
use Temporal\Exception\Failure\ActivityFailure;
use Temporal\Workflow;

class PurgeExpiredExportsWorkflow implements PurgeExpiredExportsWorkflowInterface
{
    public function run(): Generator
    {
        $activity = Temporal::newActivity()
            ->withStartToCloseTimeout(
                CarbonInterval::seconds((int) config('engine.bulk.export_purge_activity_timeout')),
            )
            ->withRetryOptions(RetryOptions::new()->withMaximumAttempts(max(1, (int) config('engine.bulk.export_purge_max_attempts'))))
            ->build(PurgeExpiredExportsActivityInterface::class);

        $logger = Workflow::getLogger();
        $execution = Workflow::getInfo()->execution;
        $run = ['workflow_id' => $execution->getID(), 'run_id' => $execution->getRunID()];

        try {
            $listed = yield $activity->tenantsWithExpiredExports();
        } catch (ActivityFailure $failure) {
            $logger->error('Export purge could not list the tenants with expired exports.', $run);

            throw $failure;
        }

        $tenantIds = array_values(array_filter(is_array($listed) ? $listed : [], is_string(...)));
        $deleted = 0;
        $failed = 0;
        $firstFailure = null;

        foreach ($tenantIds as $tenantId) {
            try {
                $deleted += (int) yield $activity->purgeTenantExports($tenantId);
            } catch (ActivityFailure $failure) {
                $failed++;
                $firstFailure ??= $failure;

                $logger->error('Purging the expired exports of a tenant failed; the remaining tenants still run.', ['tenant_id' => $tenantId, ...$run]);
            }
        }

        $outcome = ['tenants' => count($tenantIds), 'deleted' => $deleted, 'failed' => $failed, ...$run];

        if ($firstFailure instanceof ActivityFailure) {
            $logger->error('Export purge finished with failures.', $outcome);

            throw $firstFailure;
        }

        $logger->info('Export purge finished.', $outcome);
    }
}
