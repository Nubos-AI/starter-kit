<?php

declare(strict_types=1);

namespace App\Actions\Engine;

use App\Models\ActivityType;
use App\Support\ExtraColumns\ExtraColumnInput;
use App\Traits\Engine\ValidatesTypeName;
use Illuminate\Validation\ValidationException;

class CreateActivityTypeAction
{
    use ValidatesTypeName;

    public function __construct(private readonly ExtraColumnInput $extraColumns) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function execute(array $input): ActivityType
    {
        return ActivityType::query()->create($this->validatedTypeAttributes($input, (new ActivityType)->getTable()));
    }
}
