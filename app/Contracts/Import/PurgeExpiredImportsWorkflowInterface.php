<?php

declare(strict_types=1);

namespace App\Contracts\Import;

use Generator;
use Temporal\Workflow\WorkflowInterface;
use Temporal\Workflow\WorkflowMethod;

#[WorkflowInterface]
interface PurgeExpiredImportsWorkflowInterface
{
    #[WorkflowMethod(name: 'PurgeExpiredImportsWorkflow')]
    public function run(): Generator;
}
