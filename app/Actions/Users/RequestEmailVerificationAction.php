<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Models\User;
use App\Support\Users\RegisteredEmailDirectory;
use App\Support\Users\UnverifiedRegistrationDirectory;
use App\Traits\Users\ProfileValidationRules;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class RequestEmailVerificationAction
{
    use ProfileValidationRules;

    public function __construct(
        private readonly RegisteredEmailDirectory $accounts,
        private readonly UnverifiedRegistrationDirectory $registrations,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function execute(array $data): void
    {
        $validated = Validator::make(
            $this->withNormalizedEmail($data),
            ['email' => $this->emailAddressRules()],
        )->validate();

        $account = $this->accounts->accountFor((string) $validated['email']);

        if (!$account instanceof User || !$this->registrations->isUnverifiedRegistration($account)) {
            Log::info('A verification mail was requested for an address without an unverified registration.', ['user_id' => $account?->getKey()]);

            return;
        }

        $account->sendEmailVerificationNotification();

        Log::info('A new verification mail was requested for an unverified registration.', ['tenant_id' => $account->tenant_id, 'user_id' => $account->getKey()]);
    }
}
