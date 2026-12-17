<?php

declare(strict_types=1);

namespace App\Contracts\Export;

use Generator;
use Temporal\Workflow\WorkflowInterface;
use Temporal\Workflow\WorkflowMethod;

#[WorkflowInterface]
interface PurgeExpiredExportsWorkflowInterface
{
    #[WorkflowMethod(name: 'PurgeExpiredExportsWorkflow')]
    public function run(): Generator;
}
