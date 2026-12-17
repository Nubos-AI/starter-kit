<?php

declare(strict_types=1);

namespace App\Contracts\Import;

use Temporal\Activity\ActivityInterface;
use Temporal\Activity\ActivityMethod;

#[ActivityInterface(prefix: 'ImportPurge.')]
interface PurgeExpiredImportsActivityInterface
{
    /**
     * @return list<string>
     */
    #[ActivityMethod(name: 'tenantsWithImportFiles')]
    public function tenantsWithImportFiles(): array;

    #[ActivityMethod(name: 'purgeTenantImports')]
    public function purgeTenantImports(string $tenantId): int;
}
