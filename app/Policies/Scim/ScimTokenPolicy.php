<?php

declare(strict_types=1);

namespace App\Policies\Scim;

use App\Models\ScimToken;
use App\Models\User;
use App\Support\Scim\ScimAccessGuard;

class ScimTokenPolicy
{
    public function __construct(private readonly ScimAccessGuard $accessGuard) {}

    public function provision(User $user, ScimToken $token): bool
    {
        return $this->accessGuard->entitledCreator($token)?->is($user) === true;
    }
}
