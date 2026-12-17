<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Support\Temporal\TemporalScheduleGateway;
use App\Traits\Temporal\RegistersTemporalSchedules;

class TenancyScheduleRegistrar
{
    use RegistersTemporalSchedules;

    public function __construct(private readonly TemporalScheduleGateway $gateway) {}

    public function register(): void
    {
        $this->upsertIntervalSchedule(
            'domain-claim-recheck',
            'DomainClaimRechecksWorkflow',
            (int) config('tenancy.domains.recheck_interval_seconds'),
        );
    }

    private function executionTimeoutConfigKey(): string
    {
        return 'temporal.schedules';
    }
}
