<?php

declare(strict_types=1);

namespace App\Support\Engine;

use Carbon\CarbonImmutable;

class DateOffset
{
    public function add(CarbonImmutable $date, int $value, string $unit): CarbonImmutable
    {
        return match ($unit) {
            'week' => $date->addWeeks($value),
            'month' => $date->addMonthsNoOverflow($value),
            'hour' => $date->addHours($value),
            'minute' => $date->addMinutes($value),
            default => $date->addDays($value),
        };
    }

    public function sub(CarbonImmutable $date, int $value, string $unit): CarbonImmutable
    {
        return match ($unit) {
            'week' => $date->subWeeks($value),
            'month' => $date->subMonthsNoOverflow($value),
            'hour' => $date->subHours($value),
            'minute' => $date->subMinutes($value),
            default => $date->subDays($value),
        };
    }

    public function dueFrom(CarbonImmutable $reference, string $unit, string $timezone): CarbonImmutable
    {
        return $unit === 'hour'
            ? $reference
            : CarbonImmutable::parse($reference->toDateString(), $timezone)->startOfDay();
    }
}
