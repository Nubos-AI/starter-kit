<?php

declare(strict_types=1);

namespace App\Activities\Export;

use App\Actions\Export\PurgeExpiredExportsAction;
use App\Contracts\Export\PurgeExpiredExportsActivityInterface;
use App\Support\Export\ExportRetention;
use App\Support\Maintenance\MaintenanceLockRegistry;
use App\Support\Tenancy\TenantBinder;
use App\Traits\Temporal\DescribesWorkflowExecution;
use Illuminate\Support\Facades\Log;
use Throwable;

class PurgeExpiredExportsActivity implements PurgeExpiredExportsActivityInterface
{
    use DescribesWorkflowExecution;

    public function __construct(
        private readonly ExportRetention $retention,
        private readonly MaintenanceLockRegistry $maintenanceLocks,
        private readonly TenantBinder $tenantBinder,
        private readonly PurgeExpiredExportsAction $purgeExpiredExports,
    ) {}

    /**
     * @return list<string>
     */
    public function tenantsWithExpiredExports(): array
    {
        return $this->retention->tenantIdsWithExpiredExports($this->maintenanceLocks->lockedTenantIds());
    }

    /**
     * @throws Throwable
     */
    public function purgeTenantExports(string $tenantId): int
    {
        try {
            $deleted = $this->tenantBinder->run($tenantId, fn (): int => $this->purgeExpiredExports->execute($tenantId));
        } catch (Throwable $failure) {
            Log::error('Purging the expired exports of a tenant failed.', ['tenant_id' => $tenantId, 'error' => $failure::class, ...$this->workflowExecution()]);

            throw $failure;
        }

        Log::info('Expired exports of a tenant purged.', ['tenant_id' => $tenantId, 'deleted' => $deleted, ...$this->workflowExecution()]);

        return $deleted;
    }
}
