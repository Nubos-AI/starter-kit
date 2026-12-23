<?php

declare(strict_types=1);

namespace App\Support\ExtraColumns;

use App\DTOs\ExtraColumns\ExtraColumnData;
use App\Enums\ExtraColumns\ExtraColumnSurface;
use App\Models\FieldDefinition;
use App\Support\CustomFields\FieldTypeRegistry;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ExtraColumnInput
{
    public static string $payloadKey = 'extra_columns';

    public function __construct(
        protected readonly ExtraColumnRegistry $registry,
        protected readonly FieldTypeRegistry $fieldTypes,
    ) {}

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(string $table, ExtraColumnSurface $surface = ExtraColumnSurface::Form, bool $isLocked = false, string $pathPrefix = ''): array
    {
        $columns = $this->columns($table, $surface, $isLocked);

        if ($columns === []) {
            return [];
        }

        $hasRequiredColumn = array_any($columns, static fn (ExtraColumnData $column): bool => $column->isRequired);
        $rules = [$this->payloadPath($pathPrefix) => ['sometimes', 'array', ...($hasRequiredColumn ? ['filled'] : [])]];

        foreach ($columns as $column) {
            $rules[$this->path($column, $pathPrefix)] = [
                $column->isRequired ? $this->requiredRule($pathPrefix) : 'nullable',
                ...array_values($this->fieldTypes->handlerFor($column->type)->validationRules($this->fieldOf($column))),
                ...$column->rules,
            ];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(string $table, ExtraColumnSurface $surface = ExtraColumnSurface::Form, bool $isLocked = false, string $pathPrefix = ''): array
    {
        $attributes = [];

        foreach ($this->columns($table, $surface, $isLocked) as $column) {
            $attributes[$this->path($column, $pathPrefix)] = (string) __($column->label);
        }

        return $attributes;
    }

    /**
     * @param  array<array-key, mixed>  $validated
     * @return array<string, mixed>
     */
    public function values(string $table, array $validated, ExtraColumnSurface $surface = ExtraColumnSurface::Form, bool $isLocked = false): array
    {
        $payload = $validated[static::$payloadKey] ?? null;

        if (!is_array($payload)) {
            return [];
        }

        $values = [];

        foreach ($this->columns($table, $surface, $isLocked) as $column) {
            if (!array_key_exists($column->key, $payload)) {
                continue;
            }

            $values[$column->key] = $this->fieldTypes->handlerFor($column->type)->cast($payload[$column->key], $this->fieldOf($column));
        }

        return $values;
    }

    /**
     * @param  array<array-key, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validated(string $table, array $input, ExtraColumnSurface $surface = ExtraColumnSurface::Form, bool $isLocked = false): array
    {
        $rules = $this->rules($table, $surface, $isLocked);

        if ($rules === []) {
            return [];
        }

        $validated = Validator::make($input, $rules, [], $this->attributes($table, $surface, $isLocked))->validate();

        return $this->values($table, $validated, $surface, $isLocked);
    }

    /**
     * @return list<ExtraColumnData>
     */
    protected function columns(string $table, ExtraColumnSurface $surface, bool $isLocked): array
    {
        $columns = $this->registry->on($table, $surface);

        if (!$isLocked) {
            return $columns;
        }

        return array_values(array_filter($columns, static fn (ExtraColumnData $column): bool => $column->isEditableWhenLocked));
    }

    protected function requiredRule(string $pathPrefix): string
    {
        $payloadPath = $this->payloadPath($pathPrefix);

        return "required_with:{$payloadPath}";
    }

    protected function payloadPath(string $pathPrefix): string
    {
        $payloadKey = static::$payloadKey;

        return "{$pathPrefix}{$payloadKey}";
    }

    protected function path(ExtraColumnData $column, string $pathPrefix): string
    {
        $payloadPath = $this->payloadPath($pathPrefix);

        return "{$payloadPath}.{$column->key}";
    }

    protected function fieldOf(ExtraColumnData $column): FieldDefinition
    {
        return new FieldDefinition([
            'key' => $column->key,
            'field_type' => $column->type,
            'is_required' => $column->isRequired,
            'config' => ['options' => array_keys($column->options)],
        ]);
    }
}
