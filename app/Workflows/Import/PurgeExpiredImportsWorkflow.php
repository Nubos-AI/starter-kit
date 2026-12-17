<?php

declare(strict_types=1);

namespace App\Workflows\Import;

use App\Contracts\Import\PurgeExpiredImportsActivityInterface;
use App\Contracts\Import\PurgeExpiredImportsWorkflowInterface;
use App\Traits\Temporal\PurgesTenantByTenant;
use Carbon\CarbonInterval;
use Generator;
use Keepsuit\LaravelTemporal\Facade\Temporal;
use Temporal\Common\RetryOptions;

class PurgeExpiredImportsWorkflow implements PurgeExpiredImportsWorkflowInterface
{
    use PurgesTenantByTenant;

    public function run(): Generator
    {
        $activity = Temporal::newActivity()
            ->withStartToCloseTimeout(
                CarbonInterval::seconds((int) config('engine.import.purge_activity_timeout')),
            )
            ->withRetryOptions(RetryOptions::new()->withMaximumAttempts(max(1, (int) config('engine.import.purge_max_attempts'))))
            ->build(PurgeExpiredImportsActivityInterface::class);

        yield from $this->purgeTenantByTenant(
            'Import purge',
            static fn () => $activity->tenantsWithImportFiles(),
            static fn (string $tenantId) => $activity->purgeTenantImports($tenantId),
        );
    }
}
