<?php

declare(strict_types=1);

namespace App\Support\ExtraColumns;

use App\DTOs\ExtraColumns\ExtraColumnData;
use App\Enums\CustomFields\FieldType;
use App\Enums\ExtraColumns\ExtraColumnSurface;
use App\Exceptions\ExtraColumns\InvalidExtraColumnException;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Model;

class ExtraColumnRegistry
{
    public static string $configKey = 'extra-columns.tables';

    /**
     * @var list<FieldType>
     */
    public static array $supportedTypes = [
        FieldType::TextShort,
        FieldType::TextLong,
        FieldType::Number,
        FieldType::Decimal,
        FieldType::Date,
        FieldType::DateTime,
        FieldType::Boolean,
        FieldType::SingleSelect,
        FieldType::Email,
        FieldType::Phone,
        FieldType::Url,
    ];

    /**
     * @var list<ExtraColumnSurface>
     */
    public static array $defaultSurfaces = [
        ExtraColumnSurface::Form,
        ExtraColumnSurface::Detail,
        ExtraColumnSurface::List,
        ExtraColumnSurface::Api,
    ];

    /**
     * @var list<string>
     */
    public static array $builtInColumns = ['id', 'tenant_id', 'created_at', 'updated_at', 'deleted_at'];

    protected static ?self $current = null;

    protected string $identifierPattern = '/\A[a-z][a-z0-9_]{0,62}\z/';

    /**
     * @var array<string, list<ExtraColumnData>>|null
     */
    protected ?array $columns = null;

    /**
     * @var array<string, true>
     */
    protected array $verifiedModels = [];

    public function __construct(protected readonly Repository $config) {}

    public static function use(?self $registry): void
    {
        static::$current = $registry;
    }

    public static function current(): ?self
    {
        return static::$current;
    }

    /**
     * @return list<string>
     */
    public function tables(): array
    {
        return array_keys(array_filter($this->all(), static fn (array $columns): bool => $columns !== []));
    }

    /**
     * @return list<ExtraColumnData>
     */
    public function for(string $table): array
    {
        return $this->all()[$table] ?? [];
    }

    /**
     * @return list<ExtraColumnData>
     */
    public function on(string $table, ExtraColumnSurface ...$surfaces): array
    {
        return array_values(array_filter($this->for($table), static fn (ExtraColumnData $column): bool => $column->isShownOn(...$surfaces)));
    }

    /**
     * @return list<string>
     */
    public function keysOf(string $table): array
    {
        return array_map(static fn (ExtraColumnData $column): string => $column->key, $this->for($table));
    }

    /**
     * @return list<string>
     */
    public function editableWhenLockedOf(string $table): array
    {
        return array_values(array_map(
            static fn (ExtraColumnData $column): string => $column->key,
            array_filter($this->for($table), static fn (ExtraColumnData $column): bool => $column->isEditableWhenLocked),
        ));
    }

    /**
     * @return array<string, string>
     */
    public function castsOf(string $table): array
    {
        $casts = [];

        foreach ($this->for($table) as $column) {
            $cast = match ($column->type) {
                FieldType::Number => 'integer',
                FieldType::Date => 'date',
                FieldType::DateTime => 'datetime',
                FieldType::Boolean => 'boolean',
                default => null,
            };

            if ($cast !== null) {
                $casts[$column->key] = $cast;
            }
        }

        return $casts;
    }

    /**
     * @throws InvalidExtraColumnException
     */
    public function verify(Model $model): void
    {
        $class = $model::class;

        if (isset($this->verifiedModels[$class])) {
            return;
        }

        $table = $model->getTable();
        $reserved = [
            ...static::$builtInColumns,
            $model->getKeyName(),
            ...$model->getFillable(),
            ...$model->getGuarded(),
            ...$model->getHidden(),
            ...array_keys($model->getCasts()),
        ];

        foreach ($this->keysOf($table) as $key) {
            if (in_array($key, $reserved, true)) {
                throw new InvalidExtraColumnException($table, $key, 'it is a built-in attribute of the model');
            }
        }

        $this->verifiedModels[$class] = true;
    }

    /**
     * @return array<string, list<ExtraColumnData>>
     *
     * @throws InvalidExtraColumnException
     */
    protected function all(): array
    {
        if ($this->columns !== null) {
            return $this->columns;
        }

        $configured = $this->config->get(static::$configKey, []);
        $columns = [];

        foreach (is_array($configured) ? $configured : [] as $table => $definitions) {
            $table = (string) $table;

            if (preg_match($this->identifierPattern, $table) !== 1) {
                throw new InvalidExtraColumnException($table, '*', 'the table name is not a plain snake_case identifier');
            }

            $columns[$table] = [];

            foreach (is_array($definitions) ? $definitions : [] as $key => $definition) {
                $columns[$table][] = $this->parse($table, (string) $key, is_array($definition) ? $definition : []);
            }
        }

        return $this->columns = $columns;
    }

    /**
     * @param  array<array-key, mixed>  $definition
     *
     * @throws InvalidExtraColumnException
     */
    protected function parse(string $table, string $key, array $definition): ExtraColumnData
    {
        if (preg_match($this->identifierPattern, $key) !== 1) {
            throw new InvalidExtraColumnException($table, $key, 'the column name is not a plain snake_case identifier');
        }

        $type = FieldType::tryFrom(is_string($definition['type'] ?? null) ? $definition['type'] : '');

        if ($type === null || !in_array($type, static::$supportedTypes, true)) {
            throw new InvalidExtraColumnException($table, $key, 'the type is not one of the supported field types');
        }

        $label = $definition['label'] ?? null;

        if (!is_string($label) || $label === '') {
            throw new InvalidExtraColumnException($table, $key, 'the label translation key is missing');
        }

        $options = $this->options($table, $key, $definition['options'] ?? []);

        if ($type === FieldType::SingleSelect && $options === []) {
            throw new InvalidExtraColumnException($table, $key, 'a select column needs at least one option');
        }

        return new ExtraColumnData(
            $key,
            $type,
            $label,
            is_string($definition['description'] ?? null) ? $definition['description'] : null,
            ($definition['required'] ?? false) === true,
            $this->rules($table, $key, $definition['rules'] ?? []),
            $options,
            $this->surfaces($table, $key, $definition['show_on'] ?? null),
            ($definition['editable_when_locked'] ?? false) === true,
        );
    }

    /**
     * @return array<string, string>
     *
     * @throws InvalidExtraColumnException
     */
    protected function options(string $table, string $key, mixed $configured): array
    {
        if (!is_array($configured)) {
            throw new InvalidExtraColumnException($table, $key, 'the options must map values to label translation keys');
        }

        $options = [];

        foreach ($configured as $value => $label) {
            if (!is_string($label) || $label === '' || (string) $value === '') {
                throw new InvalidExtraColumnException($table, $key, 'the options must map values to label translation keys');
            }

            $options[(string) $value] = $label;
        }

        return $options;
    }

    /**
     * @return list<string>
     *
     * @throws InvalidExtraColumnException
     */
    protected function rules(string $table, string $key, mixed $configured): array
    {
        if (!is_array($configured) || array_filter($configured, static fn (mixed $rule): bool => !is_string($rule)) !== []) {
            throw new InvalidExtraColumnException($table, $key, 'the rules must be a list of validation rule strings');
        }

        return array_values($configured);
    }

    /**
     * @return list<ExtraColumnSurface>
     *
     * @throws InvalidExtraColumnException
     */
    protected function surfaces(string $table, string $key, mixed $configured): array
    {
        if ($configured === null) {
            return static::$defaultSurfaces;
        }

        if (!is_array($configured)) {
            throw new InvalidExtraColumnException($table, $key, 'show_on must be a list of surfaces');
        }

        $surfaces = [];

        foreach ($configured as $value) {
            $surface = is_string($value) ? ExtraColumnSurface::tryFrom($value) : null;

            if ($surface === null) {
                throw new InvalidExtraColumnException($table, $key, 'show_on names an unknown surface');
            }

            $surfaces[$surface->value] = $surface;
        }

        return array_values($surfaces);
    }
}
