<?php

declare(strict_types=1);

namespace App\DTOs\Sso;

readonly class OidcClientData
{
    public function __construct(
        public string $connectionId,
        public string $tenantId,
        public string $issuerUrl,
        public string $clientId,
        public string $clientSecret,
        public string $redirectUri,
        public string $sessionKey,
    ) {}
}
