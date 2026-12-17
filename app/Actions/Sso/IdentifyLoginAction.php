<?php

declare(strict_types=1);

namespace App\Actions\Sso;

use App\DTOs\Sso\LoginIdentityData;
use App\Enums\Sso\SsoProviderBrand;
use App\Models\SsoConnection;
use App\Support\Sso\SsoConnectionLookup;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class IdentifyLoginAction
{
    public function __construct(
        private readonly SsoConnectionLookup $connections,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function execute(array $data): LoginIdentityData
    {
        $validated = Validator::make($data, ['email' => ['required', 'string', 'email', 'max:255']])->validate();

        $email = Str::lower(trim((string) $validated['email']));
        $connection = $this->connections->enabledForDomain(Str::after($email, '@'));

        if (!$connection instanceof SsoConnection || !$connection->isReadyForSignIn()) {
            return new LoginIdentityData($email, null);
        }

        Log::info('A sign-in was identified for a domain with single sign-on.', ['tenant_id' => $connection->tenant_id, 'connection_id' => $connection->getKey()]);

        return new LoginIdentityData($email, SsoProviderBrand::fromIssuer($connection->issuer_url));
    }
}
