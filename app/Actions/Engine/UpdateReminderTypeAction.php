<?php

declare(strict_types=1);

namespace App\Actions\Engine;

use App\Models\ReminderType;
use App\Support\ExtraColumns\ExtraColumnInput;
use App\Traits\Engine\ValidatesTypeName;
use Illuminate\Validation\ValidationException;

class UpdateReminderTypeAction
{
    use ValidatesTypeName;

    public function __construct(private readonly ExtraColumnInput $extraColumns) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function execute(ReminderType $reminderType, array $input): ReminderType
    {
        $reminderType->fill($this->validatedTypeAttributes($input, $reminderType->getTable(), (string) $reminderType->getKey()));
        $reminderType->save();

        return $reminderType;
    }
}
