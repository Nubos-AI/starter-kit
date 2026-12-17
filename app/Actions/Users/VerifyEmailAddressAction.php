<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Support\Facades\Log;

class VerifyEmailAddressAction
{
    public function execute(User $account): void
    {
        if ($account->hasVerifiedEmail()) {
            return;
        }

        $account->markEmailAsVerified();

        Log::info('An email address was verified through its mailed link.', ['tenant_id' => $account->tenant_id, 'user_id' => $account->getKey()]);
    }
}
