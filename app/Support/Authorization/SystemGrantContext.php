<?php

declare(strict_types=1);

namespace App\Support\Authorization;

use Closure;
use Illuminate\Container\Attributes\Scoped;

#[Scoped]
class SystemGrantContext
{
    private int $depth = 0;

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $work
     * @return TResult
     */
    public function run(Closure $work): mixed
    {
        $this->depth++;

        try {
            return $work();
        } finally {
            $this->depth--;
        }
    }

    public function isActive(): bool
    {
        return $this->depth > 0;
    }
}
