<?php

declare(strict_types=1);

namespace App\Actions\Scim;

use App\Actions\Users\SetUserStatusAction;
use App\Enums\Users\UserStatus;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;

class DeactivateScimUserAction
{
    public function __construct(private readonly SetUserStatusAction $setUserStatus) {}

    /**
     * @throws Throwable
     */
    public function execute(User $user): void
    {
        if ($user->status === UserStatus::Invited) {
            $this->withdrawInvitation($user);

            return;
        }

        $this->setUserStatus->execute($user, ['status' => UserStatus::Blocked->value]);
    }

    private function withdrawInvitation(User $user): void
    {
        $user->forceFill([
            'status' => UserStatus::Blocked,
            'invitation_token_hash' => null,
            'invitation_expires_at' => null,
        ])->save();

        Log::info('A pending invitation was withdrawn because the identity provider deactivated the invitee.', ['tenant_id' => $user->tenant_id, 'user_id' => $user->getKey()]);
    }
}
