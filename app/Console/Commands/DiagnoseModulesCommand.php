<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Modules\ExtensionDiagnostics;
use App\Support\Modules\RecordExtensionProbe;
use Illuminate\Console\Command;

class DiagnoseModulesCommand extends Command
{
    protected $signature = 'modules:diagnose';

    protected $description = 'Report duplicate extension ids and shared props, unknown extension points, missing module dependencies and record payload collisions';

    public function handle(ExtensionDiagnostics $diagnostics, RecordExtensionProbe $records): int
    {
        $problems = [...$diagnostics->problems(), ...$records->collisions()];

        if ($problems === []) {
            $this->info('No extension problems found');

            return self::SUCCESS;
        }

        foreach ($problems as $problem) {
            $this->error($problem);
        }

        return self::FAILURE;
    }
}
