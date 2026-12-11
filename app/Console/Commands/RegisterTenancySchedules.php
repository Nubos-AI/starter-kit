<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Tenancy\TenancyScheduleRegistrar;
use Illuminate\Console\Command;

class RegisterTenancySchedules extends Command
{
    protected $signature = 'tenancy:register-schedules';

    protected $description = 'Register the Temporal schedule that rechecks every verified own domain and withdraws the verification of a domain that no longer points at the platform';

    public function handle(TenancyScheduleRegistrar $registrar): int
    {
        $registrar->register();

        $this->info('Tenancy Temporal schedule registered.');

        return self::SUCCESS;
    }
}
