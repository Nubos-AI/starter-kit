<?php

declare(strict_types=1);

namespace App\Activities\Import;

use App\Actions\Import\PurgeExpiredImportsAction;
use App\Contracts\Import\PurgeExpiredImportsActivityInterface;
use App\Support\Import\ImportRetention;
use App\Support\Maintenance\MaintenanceLockRegistry;
use App\Support\Temporal\ProcessStepRunner;
use App\Support\Tenancy\TenantBinder;

class PurgeExpiredImportsActivity implements PurgeExpiredImportsActivityInterface
{
    public function __construct(
        private readonly ImportRetention $retention,
        private readonly MaintenanceLockRegistry $maintenanceLocks,
        private readonly TenantBinder $tenantBinder,
        private readonly PurgeExpiredImportsAction $purgeExpiredImports,
        private readonly ProcessStepRunner $steps,
    ) {}

    /**
     * @return list<string>
     */
    public function tenantsWithImportFiles(): array
    {
        return $this->retention->tenantIdsWithImportFiles($this->maintenanceLocks->lockedTenantIds());
    }

    public function purgeTenantImports(string $tenantId): int
    {
        return $this->steps->run(
            'import.purge-expired',
            ['tenant_id' => $tenantId],
            fn (): int => $this->tenantBinder->run($tenantId, fn (): int => $this->purgeExpiredImports->execute($tenantId)),
        );
    }
}
