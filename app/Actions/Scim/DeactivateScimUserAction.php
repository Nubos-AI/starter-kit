<?php

declare(strict_types=1);

namespace App\Actions\Scim;

use App\Actions\Users\SetUserStatusAction;
use App\Enums\Users\UserStatus;
use App\Models\User;
use Throwable;

class DeactivateScimUserAction
{
    public function __construct(private readonly SetUserStatusAction $setUserStatus) {}

    /**
     * @throws Throwable
     */
    public function execute(User $user): void
    {
        $this->setUserStatus->execute($user, ['status' => UserStatus::Blocked->value]);
    }
}
