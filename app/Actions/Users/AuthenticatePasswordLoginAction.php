<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Enums\Users\PasswordLoginRefusal;
use App\Models\User;
use App\Support\Sso\SsoEnforcementGate;
use App\Support\Users\LoginAccountLimiter;
use App\Support\Users\RegisteredEmailDirectory;
use App\Support\Users\UnverifiedRegistrationDirectory;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthenticatePasswordLoginAction
{
    private static ?string $decoyHash = null;

    public function __construct(
        private readonly LoginAccountLimiter $limiter,
        private readonly RegisteredEmailDirectory $accounts,
        private readonly SsoEnforcementGate $enforcement,
        private readonly Hasher $hasher,
        private readonly UnverifiedRegistrationDirectory $registrations,
    ) {}

    /**
     * @throws ValidationException
     */
    public function execute(string $field, string $login, string $password, string $clientAddress): ?User
    {
        $account = LoginAccountLimiter::accountOf($login);

        $this->limiter->reserve($account, $clientAddress, $field);

        $user = $this->accounts->signInAccountFor($field, $login);
        $secret = $user instanceof User && $user->password !== null ? $user->password : $this->decoyHash();
        $matches = $this->hasher->check($password, $secret);

        if (!$user instanceof User) {
            return $this->refuse($account, $clientAddress, PasswordLoginRefusal::UnknownAccount);
        }

        $refusal = $this->refusalOf($user, $matches);

        if ($refusal instanceof PasswordLoginRefusal) {
            return $this->refuse($account, $clientAddress, $refusal);
        }

        $this->limiter->succeeded($account, $clientAddress);

        Log::info('A password login was accepted.', [
            'user_id' => $user->id,
            'tenant_id' => $user->tenant_id,
        ]);

        return $user;
    }

    private function refusalOf(User $user, bool $matches): ?PasswordLoginRefusal
    {
        if (!$user->status->canAuthenticate()) {
            return PasswordLoginRefusal::Status;
        }

        if ($this->enforcement->blocksLocalLogin($user)) {
            return PasswordLoginRefusal::SsoEnforced;
        }

        if (!$matches) {
            return PasswordLoginRefusal::Password;
        }

        if ($this->registrations->isUnverifiedRegistration($user)) {
            return PasswordLoginRefusal::UnverifiedEmail;
        }

        return null;
    }

    private function refuse(string $account, string $clientAddress, PasswordLoginRefusal $reason): null
    {
        Log::info('A password login was refused.', [
            'account_key' => $this->limiter->accountKey($account),
            'client_address' => $clientAddress,
            'reason' => $reason->value,
        ]);

        return null;
    }

    private function decoyHash(): string
    {
        return self::$decoyHash ??= $this->hasher->make(Str::random(64));
    }
}
