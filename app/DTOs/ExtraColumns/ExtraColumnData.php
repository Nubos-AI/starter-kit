<?php

declare(strict_types=1);

namespace App\DTOs\ExtraColumns;

use App\Enums\CustomFields\FieldType;
use App\Enums\ExtraColumns\ExtraColumnSurface;

readonly class ExtraColumnData
{
    /**
     * @param  list<string>  $rules
     * @param  array<string, string>  $options
     * @param  list<ExtraColumnSurface>  $surfaces
     */
    public function __construct(
        public string $key,
        public FieldType $type,
        public string $label,
        public ?string $description,
        public bool $isRequired,
        public array $rules,
        public array $options,
        public array $surfaces,
        public bool $isEditableWhenLocked,
    ) {}

    public function isShownOn(ExtraColumnSurface ...$surfaces): bool
    {
        foreach ($surfaces as $surface) {
            if (in_array($surface, $this->surfaces, true)) {
                return true;
            }
        }

        return false;
    }
}
