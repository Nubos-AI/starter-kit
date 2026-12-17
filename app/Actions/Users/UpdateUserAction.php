<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Enums\Users\UserStatus;
use App\Models\User;
use App\Support\ExtraColumns\ExtraColumnInput;
use App\Support\Localization\SupportedLocales;
use App\Support\Users\RegisteredEmailDirectory;
use App\Traits\Users\ProfileValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class UpdateUserAction
{
    use ProfileValidationRules;

    public function __construct(
        private readonly ExtraColumnInput $extraColumns,
        private readonly SupportedLocales $locales,
        private readonly RegisteredEmailDirectory $accounts,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function execute(User $user, array $attributes): User
    {
        $table = $user->getTable();

        $rules = $user->status === UserStatus::Invited
            ? [...$this->personalDetailsRules(), 'email' => $this->invitedEmailRules($user)]
            : $this->personalDetailsRules();

        $validated = Validator::make(
            $this->withNormalizedEmail($attributes),
            [...$rules, 'locale' => $this->localeRules($this->locales->all()), ...$this->extraColumns->rules($table)],
            [],
            $this->extraColumns->attributes($table),
        )->validate();

        if (isset($validated['email']) && $this->isHeldElsewhere($user, (string) $validated['email'])) {
            Log::info('The new address of an invited user was not taken over because it belongs to another account.', ['tenant_id' => $user->tenant_id, 'user_id' => $user->getKey()]);

            unset($validated['email']);
        }

        $user->fill([
            ...Arr::except($validated, [ExtraColumnInput::$payloadKey]),
            ...$this->extraColumns->values($table, $validated),
        ]);

        $user->save();

        return $user;
    }

    /**
     * @return array<int, Unique|ValidationRule|array<mixed>|string>
     */
    private function invitedEmailRules(User $user): array
    {
        return [
            ...$this->emailAddressRules(),
            Rule::unique(User::class)->ignore($user->getKey())->where('tenant_id', $user->tenant_id),
        ];
    }

    private function isHeldElsewhere(User $user, string $email): bool
    {
        $holder = $this->accounts->accountFor($email);

        return $holder instanceof User && !$holder->is($user);
    }
}
