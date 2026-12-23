<?php

declare(strict_types=1);

namespace App\Support\Users;

use App\Models\PushSubscription;
use App\Models\User;
use App\Models\UserIdentity;

class UserCredentialWiper
{
    public function __construct(private readonly UserSessionInvalidator $sessionInvalidator) {}

    public function wipe(User $user): void
    {
        $this->sessionInvalidator->invalidate($user);

        $user->passkeys()->delete();
        PushSubscription::ownedAcrossTenantsBy($user)->delete();

        UserIdentity::withoutTenantScope()
            ->where('user_id', $user->getKey())
            ->delete();

        $user->forceFill([
            'password' => null,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'remember_token' => null,
        ]);
    }
}
