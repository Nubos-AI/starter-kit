<?php

declare(strict_types=1);

namespace App\Traits\Temporal;

use Closure;
use Generator;
use Temporal\Exception\Failure\ActivityFailure;
use Temporal\Workflow;

trait PurgesTenantByTenant
{
    /**
     * @param  Closure(): mixed  $listTenants
     * @param  Closure(string): mixed  $purgeTenant
     */
    private function purgeTenantByTenant(string $purge, Closure $listTenants, Closure $purgeTenant): Generator
    {
        $logger = Workflow::getLogger();
        $execution = Workflow::getInfo()->execution;
        $run = ['workflow_id' => $execution->getID(), 'run_id' => $execution->getRunID()];

        try {
            $listed = yield $listTenants();
        } catch (ActivityFailure $failure) {
            $logger->error("{$purge} could not list the tenants with expired files.", $run);

            throw $failure;
        }

        $tenantIds = array_values(array_filter(is_array($listed) ? $listed : [], is_string(...)));
        $deleted = 0;
        $failed = 0;
        $firstFailure = null;

        foreach ($tenantIds as $tenantId) {
            try {
                $deleted += (int) yield $purgeTenant($tenantId);
            } catch (ActivityFailure $failure) {
                $failed++;
                $firstFailure ??= $failure;

                $logger->error("{$purge} failed for a tenant; the remaining tenants still run.", ['tenant_id' => $tenantId, ...$run]);
            }
        }

        $outcome = ['tenants' => count($tenantIds), 'deleted' => $deleted, 'failed' => $failed, ...$run];

        if ($firstFailure instanceof ActivityFailure) {
            $logger->error("{$purge} finished with failures.", $outcome);

            throw $firstFailure;
        }

        $logger->info("{$purge} finished.", $outcome);
    }
}
