<?php

declare(strict_types=1);

namespace App\DTOs\Sso;

use App\Enums\Sso\SsoProviderBrand;

class LoginIdentityData
{
    public static string $sessionKey = 'login_identity';

    public function __construct(
        public readonly string $email,
        public readonly ?SsoProviderBrand $singleSignOn,
    ) {}

    public static function fromSession(mixed $stored): ?self
    {
        if (!is_array($stored) || !is_string($stored['email'] ?? null) || $stored['email'] === '') {
            return null;
        }

        $brand = is_string($stored['single_sign_on'] ?? null) ? SsoProviderBrand::tryFrom($stored['single_sign_on']) : null;

        return new self($stored['email'], $brand);
    }

    /**
     * @return array{email: string, single_sign_on: string|null}
     */
    public function toSession(): array
    {
        return ['email' => $this->email, 'single_sign_on' => $this->singleSignOn?->value];
    }

    /**
     * @return array{email: string, singleSignOn: string|null}
     */
    public function toPayload(): array
    {
        return ['email' => $this->email, 'singleSignOn' => $this->singleSignOn?->value];
    }
}
