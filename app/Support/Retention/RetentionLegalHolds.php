<?php

declare(strict_types=1);

namespace App\Support\Retention;

use App\Models\RetentionLegalHold;
use Illuminate\Database\Eloquent\Builder;

class RetentionLegalHolds
{
    /**
     * @param  list<string>  $keys
     * @return list<string>
     */
    public function heldAmong(string $category, string $subjectType, array $keys): array
    {
        if ($keys === []) {
            return [];
        }

        return array_values(array_map('strval', RetentionLegalHold::query()
            ->whereNull('released_at')
            ->where('subject_type', $subjectType)
            ->whereIn('subject_id', $keys)
            ->where(static fn (Builder $scope): Builder => $scope->whereNull('category')->orWhere('category', $category))
            ->distinct()
            ->pluck('subject_id')
            ->all()));
    }
}
