<?php

declare(strict_types=1);

namespace App\DTOs\Retention;

use App\Enums\Retention\RetentionMode;

readonly class RetentionRuleData
{
    public function __construct(
        public string $category,
        public RetentionMode $mode,
        public ?int $retainDays,
        public bool $isEnabled,
    ) {}
}
