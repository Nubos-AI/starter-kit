<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Enums\Users\UserStatus;
use App\Models\User;
use App\Support\ExtraColumns\ExtraColumnInput;
use App\Support\Localization\SupportedLocales;
use App\Traits\Users\ProfileValidationRules;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

class UpdateUserAction
{
    use ProfileValidationRules;

    public function __construct(
        private readonly ExtraColumnInput $extraColumns,
        private readonly SupportedLocales $locales,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function execute(User $user, array $attributes): User
    {
        $table = $user->getTable();

        $rules = $user->status === UserStatus::Invited
            ? $this->profileRules((string) $user->getKey())
            : $this->personalDetailsRules();

        $validated = Validator::make(
            $this->withNormalizedEmail($attributes),
            [...$rules, 'locale' => $this->localeRules($this->locales->all()), ...$this->extraColumns->rules($table)],
            [],
            $this->extraColumns->attributes($table),
        )->validate();

        $user->fill([
            ...Arr::except($validated, [ExtraColumnInput::$payloadKey]),
            ...$this->extraColumns->values($table, $validated),
        ]);

        $user->save();

        return $user;
    }
}
