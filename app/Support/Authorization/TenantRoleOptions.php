<?php

declare(strict_types=1);

namespace App\Support\Authorization;

use App\Models\Role;
use Illuminate\Database\Eloquent\Builder;

class TenantRoleOptions
{
    /**
     * @return list<array{value: string, label: string}>
     */
    public function assignable(): array
    {
        return $this->optionsOf(Role::query()->whereNull('authority'));
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function all(): array
    {
        return $this->optionsOf(Role::query());
    }

    /**
     * @param  Builder<Role>  $roles
     * @return list<array{value: string, label: string}>
     */
    private function optionsOf(Builder $roles): array
    {
        return array_values(
            $roles
                ->orderBy('name')
                ->get()
                ->map(static fn (Role $role): array => [
                    'value' => (string) $role->getKey(),
                    'label' => $role->name,
                ])
                ->all(),
        );
    }
}
