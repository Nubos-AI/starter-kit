<?php

declare(strict_types=1);

namespace App\Support\ExtraColumns;

use App\DTOs\ExtraColumns\ExtraColumnData;
use App\Enums\CustomFields\FieldType;
use App\Enums\ExtraColumns\ExtraColumnSurface;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Number;

class ExtraColumnPresenter
{
    /**
     * @var list<ExtraColumnSurface>
     */
    public static array $sharedSurfaces = [ExtraColumnSurface::Form, ExtraColumnSurface::Detail, ExtraColumnSurface::List];

    public function __construct(protected readonly ExtraColumnRegistry $registry) {}

    /**
     * @return array<string, array<string, list<array<string, mixed>>>>
     */
    public function shared(): array
    {
        $shared = [];

        foreach ($this->registry->tables() as $table) {
            foreach (static::$sharedSurfaces as $surface) {
                $shared[$table][$surface->value] = $this->definitions($table, $surface);
            }
        }

        return $shared;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function definitions(string $table, ExtraColumnSurface $surface): array
    {
        return array_map(fn (ExtraColumnData $column): array => [
            'key' => $column->key,
            'field_type' => $column->type->value,
            'label' => (string) __($column->label),
            'description' => $column->description === null ? null : (string) __($column->description),
            'is_required' => $column->isRequired,
            'is_editable_when_locked' => $column->isEditableWhenLocked,
            'config' => ['options' => $this->options($column)],
        ], $this->registry->on($table, $surface));
    }

    /**
     * @return list<array{key: string, label: string, value: string}>
     */
    public function display(Model $model, ExtraColumnSurface $surface, string $locale): array
    {
        $rows = [];

        foreach ($this->registry->on($model->getTable(), $surface) as $column) {
            $value = $this->format($column, $model->getAttribute($column->key), $locale);

            if ($value === null) {
                continue;
            }

            $rows[] = ['key' => $column->key, 'label' => (string) __($column->label, [], $locale), 'value' => $value];
        }

        return $rows;
    }

    /**
     * @return list<array{key: string, label: string}>
     */
    public function headers(string $table, ExtraColumnSurface $surface, string $locale): array
    {
        return array_map(
            static fn (ExtraColumnData $column): array => ['key' => $column->key, 'label' => (string) __($column->label, [], $locale)],
            $this->registry->on($table, $surface),
        );
    }

    /**
     * @return list<array{key: string, label: string, value: string|null}>
     */
    public function cells(Model $model, ExtraColumnSurface $surface, string $locale): array
    {
        return array_map(fn (ExtraColumnData $column): array => [
            'key' => $column->key,
            'label' => (string) __($column->label, [], $locale),
            'value' => $this->format($column, $model->getAttribute($column->key), $locale),
        ], $this->registry->on($model->getTable(), $surface));
    }

    /**
     * @return list<string|null>
     */
    public function row(Model $model, ExtraColumnSurface $surface, string $locale): array
    {
        return array_map(
            fn (ExtraColumnData $column): ?string => $this->format($column, $model->getAttribute($column->key), $locale),
            $this->registry->on($model->getTable(), $surface),
        );
    }

    public function format(ExtraColumnData $column, mixed $value, string $locale): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match (true) {
            $column->type === FieldType::Boolean => (string) __($value ? 'i18n.backend.support.extra_columns.boolean_true' : 'i18n.backend.support.extra_columns.boolean_false', [], $locale),
            $column->type === FieldType::SingleSelect => (string) __($column->options[(string) $value] ?? (string) $value, [], $locale),
            $value instanceof CarbonInterface && $column->type === FieldType::Date => $value->locale($locale)->isoFormat('L'),
            $value instanceof CarbonInterface => $value->locale($locale)->isoFormat('L LT'),
            is_int($value) || is_float($value) => (string) Number::format($value, locale: $locale),
            is_scalar($value) => (string) $value,
            default => null,
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    protected function options(ExtraColumnData $column): array
    {
        $options = [];

        foreach ($column->options as $value => $label) {
            $options[] = ['value' => (string) $value, 'label' => (string) __($label)];
        }

        return $options;
    }
}
