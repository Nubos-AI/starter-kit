<?php

declare(strict_types=1);

namespace App\Contracts\Engine;

use App\DTOs\Engine\RecordPurgeData;
use Temporal\Activity\ActivityInterface;
use Temporal\Activity\ActivityMethod;

#[ActivityInterface(prefix: 'record-purge.')]
interface PurgeRecordFilesActivityInterface
{
    #[ActivityMethod(name: 'deleteRecordFiles')]
    public function deleteRecordFiles(RecordPurgeData $input): int;
}
