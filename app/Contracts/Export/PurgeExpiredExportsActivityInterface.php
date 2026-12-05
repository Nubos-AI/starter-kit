<?php

declare(strict_types=1);

namespace App\Contracts\Export;

use Temporal\Activity\ActivityInterface;
use Temporal\Activity\ActivityMethod;

#[ActivityInterface(prefix: 'ExportPurge.')]
interface PurgeExpiredExportsActivityInterface
{
    /**
     * @return list<string>
     */
    #[ActivityMethod(name: 'tenantsWithExpiredExports')]
    public function tenantsWithExpiredExports(): array;

    #[ActivityMethod(name: 'purgeTenantExports')]
    public function purgeTenantExports(string $tenantId): int;
}
