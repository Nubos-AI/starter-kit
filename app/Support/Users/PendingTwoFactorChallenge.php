<?php

declare(strict_types=1);

namespace App\Support\Users;

use App\Models\User;
use App\Support\Sso\SsoEnforcementGate;
use App\Support\Temporal\ProcessFingerprints;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Date;

class PendingTwoFactorChallenge
{
    private string $accountKey = 'login.id';

    private string $rememberKey = 'login.remember';

    private string $issuedAtKey = 'login.issued_at';

    private string $credentialKey = 'login.credential';

    public function __construct(
        private readonly ProcessFingerprints $fingerprints,
        private readonly SsoEnforcementGate $enforcement,
        private readonly Repository $config,
    ) {}

    public function bind(Session $session, User $user): void
    {
        $session->put([
            $this->issuedAtKey => Date::now()->getTimestamp(),
            $this->credentialKey => $this->credentialOf($user),
        ]);
    }

    public function isOutdated(Session $session): bool
    {
        if (!$session->has($this->accountKey)) {
            return false;
        }

        $issuedAt = $session->get($this->issuedAtKey);
        $credential = $session->get($this->credentialKey);

        if (!is_int($issuedAt) || !is_string($credential) || $this->isExpired($issuedAt)) {
            return true;
        }

        $user = User::query()->whereKey($session->get($this->accountKey))->first();

        return !$user instanceof User
            || !hash_equals($credential, $this->credentialOf($user))
            || !$user->status->canAuthenticate()
            || $this->enforcement->blocksLocalLogin($user);
    }

    public function forget(Session $session): void
    {
        $session->forget([$this->accountKey, $this->rememberKey, $this->issuedAtKey, $this->credentialKey]);
    }

    private function isExpired(int $issuedAt): bool
    {
        $minutes = (int) $this->config->get('fortify.two_factor_challenge_minutes');

        return Date::now()->getTimestamp() - $issuedAt > $minutes * 60;
    }

    private function credentialOf(User $user): string
    {
        return $this->fingerprints->of([(string) $user->getKey(), $user->password, $user->two_factor_secret]);
    }
}
