<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Models\User;
use App\Traits\Tenancy\SeatsPersonsInTenants;

class TenantPersonResolver
{
    use SeatsPersonsInTenants;

    public function __construct(private readonly TenantUserIdResolver $members) {}

    public function personIn(User $person, string $tenantId): ?User
    {
        if ($person->tenant_id === $tenantId) {
            return $person;
        }

        if ($this->members->resolve($tenantId, [(string) $person->getKey()]) === []) {
            return null;
        }

        return $this->seat(clone $person, $tenantId);
    }
}
