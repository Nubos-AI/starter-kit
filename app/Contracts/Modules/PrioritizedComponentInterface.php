<?php

declare(strict_types=1);

namespace App\Contracts\Modules;

interface PrioritizedComponentInterface
{
    public function priority(): int;
}
