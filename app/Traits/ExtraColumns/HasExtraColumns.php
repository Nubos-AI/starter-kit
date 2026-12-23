<?php

declare(strict_types=1);

namespace App\Traits\ExtraColumns;

use App\Enums\CustomFields\FieldType;
use App\Enums\ExtraColumns\ExtraColumnSurface;
use App\Exceptions\ExtraColumns\InvalidExtraColumnException;
use App\Support\ExtraColumns\ExtraColumnRegistry;
use Carbon\CarbonInterface;

trait HasExtraColumns
{
    /**
     * @throws InvalidExtraColumnException
     */
    public function initializeModelAttributes()
    {
        parent::initializeModelAttributes();

        $this->applyExtraColumns();
    }

    /**
     * @return list<string>
     */
    public function extraColumnsEditableWhenLocked(): array
    {
        return ExtraColumnRegistry::current()?->editableWhenLockedOf($this->getTable()) ?? [];
    }

    public function isChangingOnlyReleasedExtraColumns(): bool
    {
        $released = $this->extraColumnsEditableWhenLocked();
        $changed = array_diff(array_keys($this->getDirty()), [$this->getUpdatedAtColumn()]);

        return $released !== [] && $changed !== [] && array_diff($changed, $released) === [];
    }

    /**
     * @return array<string, mixed>
     */
    public function extraColumnValues(ExtraColumnSurface ...$surfaces): array
    {
        $registry = ExtraColumnRegistry::current();

        if ($registry === null) {
            return [];
        }

        $values = [];

        foreach ($registry->on($this->getTable(), ...$surfaces) as $column) {
            $value = $this->getAttribute($column->key);

            $values[$column->key] = match (true) {
                $value instanceof CarbonInterface && $column->type === FieldType::Date => $value->toDateString(),
                $value instanceof CarbonInterface => $value->toIso8601ZuluString(),
                default => $value,
            };
        }

        return $values;
    }

    /**
     * @throws InvalidExtraColumnException
     */
    protected function applyExtraColumns(): void
    {
        $registry = ExtraColumnRegistry::current();

        if ($registry === null) {
            return;
        }

        $keys = $registry->keysOf($this->getTable());

        if ($keys === []) {
            return;
        }

        $registry->verify($this);
        $this->mergeFillable($keys);
        $this->mergeCasts($registry->castsOf($this->getTable()));
    }
}
