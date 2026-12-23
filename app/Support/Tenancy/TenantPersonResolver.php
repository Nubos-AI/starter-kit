<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Models\User;
use App\Traits\Tenancy\SeatsPersonsInTenants;
use Illuminate\Database\Eloquent\ModelNotFoundException;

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

    public function memberById(string $tenantId, ?string $userId): ?User
    {
        $person = $userId === null ? null : User::query()->whereKey($userId)->first();

        return $person instanceof User ? $this->personIn($person, $tenantId) : null;
    }

    /**
     * @throws ModelNotFoundException<User>
     */
    public function requireMemberById(string $tenantId, string $userId): User
    {
        return $this->memberById($tenantId, $userId) ?? throw (new ModelNotFoundException)->setModel(User::class, [$userId]);
    }
}
