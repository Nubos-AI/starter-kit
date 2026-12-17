<?php

declare(strict_types=1);

namespace App\Support\Users;

use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginAccountLimiter
{
    public int $decaySeconds = 3600;

    public function __construct(
        private readonly RateLimiter $limiter,
        private readonly Repository $config,
    ) {}

    public static function accountOf(string $login): string
    {
        return Str::transliterate(Str::lower($login));
    }

    /**
     * @throws ValidationException
     */
    public function reserve(string $account, string $clientAddress, string $field): void
    {
        $key = $this->accountKey($account);

        if ($this->limiter->increment($key, $this->decaySeconds) <= $this->attempts() || $this->isKnownClient($account, $clientAddress)) {
            return;
        }

        $this->limiter->decrement($key, $this->decaySeconds);

        Log::info('A password login was refused because its account exceeded the hourly attempt limit.', ['account_key' => $key]);

        throw ValidationException::withMessages([$field => __('auth.throttle', ['seconds' => $this->limiter->availableIn($key)])]);
    }

    public function succeeded(string $account, string $clientAddress): void
    {
        $this->limiter->decrement($this->accountKey($account), $this->decaySeconds);

        $knownKey = $this->knownClientKey($account, $clientAddress);

        $this->limiter->clear($knownKey);
        $this->limiter->increment($knownKey, (int) $this->config->get('fortify.login_known_client_days') * 86400);
    }

    public function accountKey(string $account): string
    {
        $hash = hash('sha256', $account);

        return "login-account:{$hash}";
    }

    private function isKnownClient(string $account, string $clientAddress): bool
    {
        return $this->limiter->attempts($this->knownClientKey($account, $clientAddress)) > 0;
    }

    private function attempts(): int
    {
        return (int) $this->config->get('fortify.login_attempts_per_account_per_hour');
    }

    private function knownClientKey(string $account, string $clientAddress): string
    {
        $hash = hash('sha256', "{$account}|{$clientAddress}");

        return "login-known-client:{$hash}";
    }
}
