<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Export\ExportScheduleRegistrar;
use Illuminate\Console\Command;

class RegisterExportSchedules extends Command
{
    protected $signature = 'exports:register-schedules';

    protected $description = 'Register the Temporal schedule that purges export files and jobs once their retention window has elapsed';

    public function handle(ExportScheduleRegistrar $registrar): int
    {
        $registrar->register();

        $this->info('Export Temporal schedule registered.');

        return self::SUCCESS;
    }
}
