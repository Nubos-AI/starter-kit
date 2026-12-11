<?php

declare(strict_types=1);

namespace App\Exceptions\ExtraColumns;

use RuntimeException;

class InvalidExtraColumnException extends RuntimeException
{
    public function __construct(public readonly string $table, public readonly string $column, string $reason)
    {
        parent::__construct("Extra column [{$table}.{$column}] is invalid: {$reason}.");
    }
}
