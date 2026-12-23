<?php

declare(strict_types=1);

namespace App\Actions\Authorization;

use App\Models\Role;
use App\Models\User;
use App\Support\Authorization\RoleAuthorityGuard;
use App\Support\Authorization\RoleInputRules;
use App\Support\ExtraColumns\ExtraColumnInput;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Throwable;

class CreateRoleAction
{
    public function __construct(
        private readonly SyncRolePermissionsAction $syncRolePermissions,
        private readonly RoleAuthorityGuard $authorityGuard,
        private readonly RoleInputRules $rules,
        private readonly ExtraColumnInput $extraColumns,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws Throwable
     */
    public function execute(User $actingUser, array $input): Role
    {
        $table = (new Role)->getTable();

        $validated = Validator::make(
            $input,
            [...$this->rules->all($actingUser), ...$this->extraColumns->rules($table)],
            [],
            $this->extraColumns->attributes($table),
        )->validate();

        $this->authorityGuard->assertMayChange($actingUser, $validated, null);
        $this->authorityGuard->assertMayChangeSubteamVisibility($actingUser, $validated, false);

        $attributes = [
            'name' => $validated['name'],
            'scope' => $validated['scope'],
            'authority' => $validated['authority'] ?? null,
            ...$this->extraColumns->values($table, $validated),
        ];

        if (array_key_exists('grants_subteam_visibility', $validated)) {
            $attributes['grants_subteam_visibility'] = (bool) $validated['grants_subteam_visibility'];
        }

        return DB::transaction(function () use ($attributes, $validated): Role {
            $role = Role::query()->create($attributes);

            if (array_key_exists('permission_ids', $validated)) {
                $this->syncRolePermissions->execute($role, ['permission_ids' => array_values($validated['permission_ids'])]);
            }

            return $role;
        });
    }
}
