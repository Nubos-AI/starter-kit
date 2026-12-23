<?php

declare(strict_types=1);

namespace App\Actions\Export;

use App\Models\ExportFieldPreset;
use App\Support\ExtraColumns\ExtraColumnInput;
use Illuminate\Support\Facades\Validator;

class UpdateExportFieldPresetAction
{
    public function __construct(private readonly ExtraColumnInput $extraColumns) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function execute(ExportFieldPreset $preset, array $input): ExportFieldPreset
    {
        $table = $preset->getTable();
        $validated = Validator::make(
            $input,
            [
                'name' => ['required', 'string', 'max:255'],
                'fields' => ['required', 'array'],
                'fields.*' => ['string'],
                ...$this->extraColumns->rules($table),
            ],
            [],
            $this->extraColumns->attributes($table),
        )->validate();

        $preset->fill([
            'name' => (string) $validated['name'],
            'fields' => array_values(array_filter($validated['fields'], is_string(...))),
            ...$this->extraColumns->values($table, $validated),
        ]);
        $preset->save();

        return $preset;
    }
}
