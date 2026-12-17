<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Enums\Users\UserStatus;
use App\Models\User;
use App\Support\Users\UserCredentialWiper;
use Illuminate\Support\Facades\DB;
use Throwable;

class RestoreUserAction
{
    public function __construct(private readonly UserCredentialWiper $credentialWiper) {}

    /**
     * @throws Throwable
     */
    public function execute(User $user, UserStatus $status): void
    {
        DB::transaction(function () use ($user, $status): void {
            $user->restore();
            $user->roleAssignments()->delete();
            $user->permissionOverrides()->delete();
            $user->teams()->detach();
            $user->forgetResolvedRoles();

            $this->credentialWiper->wipe($user);

            $user->forceFill(['status' => $status])->save();
        });
    }
}
