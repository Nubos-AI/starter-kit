<?php

declare(strict_types=1);

namespace App\Support\Export;

use App\Support\Temporal\TemporalScheduleGateway;
use App\Traits\Temporal\RegistersTemporalSchedules;

class ExportScheduleRegistrar
{
    use RegistersTemporalSchedules;

    public function __construct(private readonly TemporalScheduleGateway $gateway) {}

    public function register(): void
    {
        $this->upsertCronSchedule(
            'export-purge',
            'PurgeExpiredExportsWorkflow',
            (string) config('engine.bulk.export_purge_cron'),
            (string) config('engine.bulk.export_purge_timezone'),
        );
    }

    private function executionTimeoutConfigKey(): string
    {
        return 'temporal.schedules';
    }
}
