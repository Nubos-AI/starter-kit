<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Import\ImportScheduleRegistrar;
use Illuminate\Console\Command;

class RegisterImportSchedules extends Command
{
    protected $signature = 'imports:register-schedules';

    protected $description = 'Register the Temporal schedule that purges import uploads and error reports once their retention window has elapsed';

    public function handle(ImportScheduleRegistrar $registrar): int
    {
        $registrar->register();

        $this->info('Import Temporal schedule registered.');

        return self::SUCCESS;
    }
}
