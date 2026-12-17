<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Enums\Users\UserStatus;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class RevokeInvitationLinkAction
{
    public function execute(User $user): void
    {
        $revoked = User::query()
            ->whereKey($user->getKey())
            ->where('status', UserStatus::Invited)
            ->update([
                'invitation_token_hash' => null,
                'invitation_expires_at' => null,
            ]);

        $user->forceFill([
            'invitation_token_hash' => null,
            'invitation_expires_at' => null,
        ])->syncOriginalAttributes(['invitation_token_hash', 'invitation_expires_at']);

        Log::info('A pending invitation link was revoked because the invited address changed.', ['tenant_id' => $user->tenant_id, 'user_id' => $user->getKey(), 'revoked' => $revoked]);
    }
}
