<?php

declare(strict_types=1);

namespace App\Enums\Sso;

use Illuminate\Support\Str;

enum SsoProviderBrand: string
{
    case Microsoft = 'microsoft';

    case Generic = 'generic';

    public static function fromIssuer(?string $issuerUrl): self
    {
        $host = Str::lower((string) parse_url((string) $issuerUrl, PHP_URL_HOST));

        return match (true) {
            in_array($host, ['login.microsoftonline.com', 'sts.windows.net', 'login.microsoftonline.us'], true) => self::Microsoft,
            default => self::Generic,
        };
    }
}
