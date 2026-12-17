<?php

declare(strict_types=1);

namespace App\Workflows\Export;

use App\Contracts\Export\PurgeExpiredExportsActivityInterface;
use App\Contracts\Export\PurgeExpiredExportsWorkflowInterface;
use App\Traits\Temporal\PurgesTenantByTenant;
use Carbon\CarbonInterval;
use Generator;
use Keepsuit\LaravelTemporal\Facade\Temporal;
use Temporal\Common\RetryOptions;

class PurgeExpiredExportsWorkflow implements PurgeExpiredExportsWorkflowInterface
{
    use PurgesTenantByTenant;

    public function run(): Generator
    {
        $activity = Temporal::newActivity()
            ->withStartToCloseTimeout(
                CarbonInterval::seconds((int) config('engine.bulk.export_purge_activity_timeout')),
            )
            ->withRetryOptions(RetryOptions::new()->withMaximumAttempts(max(1, (int) config('engine.bulk.export_purge_max_attempts'))))
            ->build(PurgeExpiredExportsActivityInterface::class);

        yield from $this->purgeTenantByTenant(
            'Export purge',
            static fn () => $activity->tenantsWithExpiredExports(),
            static fn (string $tenantId) => $activity->purgeTenantExports($tenantId),
        );
    }
}
