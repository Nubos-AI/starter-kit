<?php

declare(strict_types=1);

namespace App\Support\Import;

use App\Support\Temporal\TemporalScheduleGateway;
use App\Traits\Temporal\RegistersTemporalSchedules;

class ImportScheduleRegistrar
{
    use RegistersTemporalSchedules;

    public function __construct(private readonly TemporalScheduleGateway $gateway) {}

    public function register(): void
    {
        $this->upsertCronSchedule(
            'import-purge',
            'PurgeExpiredImportsWorkflow',
            (string) config('engine.import.purge_cron'),
            (string) config('engine.import.purge_timezone'),
        );
    }

    private function executionTimeoutConfigKey(): string
    {
        return 'temporal.schedules';
    }
}
