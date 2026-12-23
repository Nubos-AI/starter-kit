<?php

declare(strict_types=1);

namespace App\Support\Reminders;

use App\Support\Engine\DateOffset;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ReminderDueResolver
{
    /**
     * @var list<string>
     */
    private array $units = ['minutes', 'hours', 'days', 'weeks', 'months'];

    public function __construct(private readonly DateOffset $dateOffset) {}

    /**
     * @param  array<string, mixed>  $due
     */
    public function resolve(array $due, CarbonImmutable $now, string $timezone): ?CarbonImmutable
    {
        return match ($due['mode'] ?? null) {
            'absolute' => $this->resolveAbsolute($due, $timezone),
            'relative' => $this->resolveRelative($due, $now->setTimezone($timezone)),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $due
     */
    private function resolveAbsolute(array $due, string $timezone): ?CarbonImmutable
    {
        $at = $due['at'] ?? null;

        if (!is_string($at) || trim($at) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($at, $timezone);
        } catch (InvalidFormatException $exception) {
            Log::warning('Reminder due instant could not be read; the reminder is created without a due date.', [
                'at' => $at,
                'reason' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $due
     */
    private function resolveRelative(array $due, CarbonImmutable $now): ?CarbonImmutable
    {
        $offset = $due['offset'] ?? null;

        if (!is_array($offset)) {
            return null;
        }

        $value = $offset['value'] ?? null;
        $unit = $offset['unit'] ?? null;

        if (!is_numeric($value) || !is_string($unit) || !in_array($unit, $this->units, true)) {
            return null;
        }

        $resolved = ($offset['direction'] ?? 'after') === 'before'
            ? $this->dateOffset->sub($now, (int) $value, Str::singular($unit))
            : $this->dateOffset->add($now, (int) $value, Str::singular($unit));

        return $this->applyTimeOfDay($resolved, $due['time_of_day'] ?? null);
    }

    private function applyTimeOfDay(CarbonImmutable $moment, mixed $timeOfDay): CarbonImmutable
    {
        if (!is_string($timeOfDay) || !preg_match('/^(\d{1,2}):(\d{2})$/', $timeOfDay, $matches)) {
            return $moment;
        }

        return $moment->setTime((int) $matches[1], (int) $matches[2]);
    }
}
