<?php

declare(strict_types=1);

namespace App\Exceptions\Retention;

use App\Enums\Retention\RetentionMode;
use RuntimeException;

class RetentionModeUnsupportedException extends RuntimeException
{
    public static function for(string $category, RetentionMode $mode): self
    {
        return new self("Retention category {$category} cannot {$mode->value} records.");
    }
}
