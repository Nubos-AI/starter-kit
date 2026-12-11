<?php

declare(strict_types=1);

namespace App\Actions\Import;

use App\Models\ImportMappingPreset;
use App\Models\ObjectType;
use App\Models\User;
use App\Support\ExtraColumns\ExtraColumnInput;
use App\Support\Import\ImportMappingValidator;
use Illuminate\Support\Facades\Validator;

class UpdateImportMappingPresetAction
{
    public function __construct(
        private readonly ImportMappingValidator $mappingValidator,
        private readonly ExtraColumnInput $extraColumns,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function execute(ObjectType $objectType, User $user, ImportMappingPreset $preset, array $input): ImportMappingPreset
    {
        $table = $preset->getTable();
        $validated = Validator::make(
            $input,
            [
                'name' => ['required', 'string', 'max:255'],
                'mapping' => ['required', 'array'],
                ...$this->extraColumns->rules($table),
            ],
            [],
            $this->extraColumns->attributes($table),
        )->validate();

        /** @var array<string, mixed> $mapping */
        $mapping = $validated['mapping'];

        $this->mappingValidator->validate($objectType, $user, $mapping);

        $preset->fill([
            'name' => (string) $validated['name'],
            'mapping' => $mapping,
            ...$this->extraColumns->values($table, $validated),
        ]);
        $preset->save();

        return $preset;
    }
}
