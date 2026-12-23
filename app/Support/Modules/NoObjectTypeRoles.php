<?php

declare(strict_types=1);

namespace App\Support\Modules;

use App\Contracts\Modules\ObjectTypeRolesInterface;
use App\Models\ObjectType;

class NoObjectTypeRoles implements ObjectTypeRolesInterface
{
    /**
     * @return list<string>
     */
    public function rolesOf(ObjectType $objectType): array
    {
        return [];
    }
}
