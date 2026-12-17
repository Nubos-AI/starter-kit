<?php

declare(strict_types=1);

namespace App\Workflows\Engine;

use App\Contracts\Engine\PurgeRecordFilesActivityInterface;
use App\Contracts\Engine\PurgeRecordFilesWorkflowInterface;
use App\DTOs\Engine\RecordPurgeData;
use App\Support\Temporal\BoundedActivityOptions;
use Carbon\CarbonInterval;
use Generator;
use Temporal\Workflow;
use Throwable;

class PurgeRecordFilesWorkflow implements PurgeRecordFilesWorkflowInterface
{
    public function run(RecordPurgeData $input): Generator
    {
        $steps = BoundedActivityOptions::make(CarbonInterval::seconds(max(1, (int) config('engine.trash.purge_activity_timeout'))))
            ->build(PurgeRecordFilesActivityInterface::class);

        try {
            $deleted = yield $steps->deleteRecordFiles($input);
        } catch (Throwable $failure) {
            Workflow::getLogger()->error('Record file purge failed.', [
                ...$this->logContext($input),
                'error' => ($failure->getPrevious() ?? $failure)->getMessage(),
            ]);

            throw $failure;
        }

        Workflow::getLogger()->info('Record file purge finished.', [...$this->logContext($input), 'deleted_files' => $deleted]);
    }

    /**
     * @return array{workflow_id: string, run_id: string|null, tenant_id: string, record_id: string}
     */
    private function logContext(RecordPurgeData $input): array
    {
        $execution = Workflow::getInfo()->execution;

        return [
            'workflow_id' => $execution->getID(),
            'run_id' => $execution->getRunID(),
            'tenant_id' => $input->tenantId,
            'record_id' => $input->recordId,
        ];
    }
}
