<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Enums\Users\UserStatus;
use App\Models\User;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class SendUserPasswordResetLinkAction
{
    private string $unreachableReason = 'i18n.backend.actions.users.send_user_password_reset_link_action.reset_links_can_only_be_sent_to_users_who';

    private string $notSentReason = 'i18n.backend.actions.users.send_user_password_reset_link_action.reset_link_not_sent';

    public function execute(User $user): void
    {
        if ($user->status !== UserStatus::Accepted) {
            throw ValidationException::withMessages(['password' => __($this->unreachableReason)]);
        }

        $status = Password::sendResetLink(['email' => $user->email]);

        if ($status !== Password::RESET_LINK_SENT) {
            throw ValidationException::withMessages(['password' => __($this->notSentReason)]);
        }
    }
}
