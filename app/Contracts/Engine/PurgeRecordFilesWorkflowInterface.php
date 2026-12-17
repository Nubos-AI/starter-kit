<?php

declare(strict_types=1);

namespace App\Contracts\Engine;

use App\DTOs\Engine\RecordPurgeData;
use Generator;
use Temporal\Workflow\WorkflowInterface;
use Temporal\Workflow\WorkflowMethod;

#[WorkflowInterface]
interface PurgeRecordFilesWorkflowInterface
{
    #[WorkflowMethod(name: 'PurgeRecordFilesWorkflow')]
    public function run(RecordPurgeData $input): Generator;
}
