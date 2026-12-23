<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class VerifyEmailAddressAction
{
    public function __construct(private readonly Hasher $hasher) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function execute(User $account, array $input): void
    {
        if ($account->hasVerifiedEmail()) {
            return;
        }

        $validated = Validator::make($input, ['password' => ['required', 'string']])->validate();

        if ($account->password === null || !$this->hasher->check((string) $validated['password'], $account->password)) {
            Log::info('An email address verification was refused because the password of the registration did not match.', ['tenant_id' => $account->tenant_id, 'user_id' => $account->getKey()]);

            throw ValidationException::withMessages(['password' => __('validation.current_password')]);
        }

        $account->markEmailAsVerified();

        Log::info('An email address was verified through its mailed link.', ['tenant_id' => $account->tenant_id, 'user_id' => $account->getKey()]);
    }
}
