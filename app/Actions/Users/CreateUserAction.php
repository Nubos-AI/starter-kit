<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Actions\Tenancy\ProvisionTenantAction;
use App\DTOs\Tenancy\TenantRegistrationData;
use App\Enums\Users\Salutation;
use App\Exceptions\Users\ExistingAccountRegistrationException;
use App\Models\User;
use App\Support\Users\RegisteredEmailDirectory;
use App\Traits\Users\PasswordValidationRules;
use App\Traits\Users\ProfileValidationRules;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use Throwable;

class CreateUserAction implements CreatesNewUsers
{
    use PasswordValidationRules;
    use ProfileValidationRules;

    public function __construct(
        private readonly ProvisionTenantAction $provisionTenant,
        private readonly RegisteredEmailDirectory $registeredEmails,
    ) {}

    /**
     * @param  array<string, string>  $input
     *
     * @throws ExistingAccountRegistrationException
     * @throws Throwable
     */
    public function create(array $input): User
    {
        $validated = Validator::make(
            $this->withNormalizedEmail($input),
            [
                'company_name' => ['required', 'string', 'max:255'],
                'salutation' => $this->salutationRules(),
                'first_name' => $this->firstNameRules(),
                'last_name' => $this->lastNameRules(),
                'email' => $this->emailAddressRules(),
                'password' => $this->passwordRules(),
            ]
        )->validate();

        $this->refuseExistingAccount($validated['email'], $validated['password']);

        try {
            return $this->provisionTenant->execute(new TenantRegistrationData(
                companyName: $validated['company_name'],
                salutation: Salutation::tryFrom((string) ($validated['salutation'] ?? '')) ?? Salutation::Unknown,
                firstName: $validated['first_name'],
                lastName: $validated['last_name'],
                email: $validated['email'],
                password: $validated['password'],
            ));
        } catch (UniqueConstraintViolationException $exception) {
            $this->refuseExistingAccount($validated['email'], $validated['password']);

            throw $exception;
        }
    }

    /**
     * @throws ExistingAccountRegistrationException
     */
    private function refuseExistingAccount(string $email, string $password): void
    {
        $account = $this->registeredEmails->accountFor($email);

        if (!$account instanceof User) {
            return;
        }

        Hash::make($password);

        throw ExistingAccountRegistrationException::for($account);
    }
}
