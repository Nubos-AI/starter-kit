<?php

declare(strict_types=1);

namespace App\Exceptions\Engine;

use RuntimeException;

class PurgedFilesNotDeletedException extends RuntimeException
{
    public function __construct(public readonly int $failedFiles)
    {
        parent::__construct("{$failedFiles} files of purged content could not be deleted.");
    }
}
