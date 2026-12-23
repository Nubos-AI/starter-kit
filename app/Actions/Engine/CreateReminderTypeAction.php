<?php

declare(strict_types=1);

namespace App\Actions\Engine;

use App\Models\ReminderType;
use App\Support\ExtraColumns\ExtraColumnInput;
use App\Traits\Engine\ValidatesTypeName;
use Illuminate\Validation\ValidationException;

class CreateReminderTypeAction
{
    use ValidatesTypeName;

    public function __construct(private readonly ExtraColumnInput $extraColumns) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function execute(array $input): ReminderType
    {
        return ReminderType::query()->create($this->validatedTypeAttributes($input, (new ReminderType)->getTable()));
    }
}
