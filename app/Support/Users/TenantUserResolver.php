<?php

declare(strict_types=1);

namespace App\Support\Users;

use App\Models\User;

class TenantUserResolver
{
    public function resolve(mixed $actingUser, string $userId): User
    {
        if (!$actingUser instanceof User || $actingUser->tenant_id === null) {
            abort(403);
        }

        return User::query()
            ->where('tenant_id', $actingUser->tenant_id)
            ->whereKey($userId)
            ->firstOrFail();
    }
}
