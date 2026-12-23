<?php

declare(strict_types=1);

namespace App\Contracts\Retention;

use App\Enums\Retention\RetentionMode;
use Carbon\CarbonInterface;

interface RetentionCategoryInterface
{
    public function key(): string;

    public function subjectType(): string;

    /**
     * @return list<RetentionMode>
     */
    public function modes(): array;

    /**
     * @return list<string>
     */
    public function expiredKeys(CarbonInterface $cutoff, ?string $afterKey, int $limit): array;

    /**
     * @param  list<string>  $keys
     */
    public function apply(RetentionMode $mode, array $keys): void;
}
