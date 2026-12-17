<?php

declare(strict_types=1);

namespace App\Activities\Engine;

use App\Actions\Engine\DeletePurgedFilesAction;
use App\Contracts\Engine\PurgeRecordFilesActivityInterface;
use App\DTOs\Engine\RecordPurgeData;
use App\Support\Temporal\ProcessStepRunner;

class PurgeRecordFilesActivity implements PurgeRecordFilesActivityInterface
{
    public function __construct(
        private readonly DeletePurgedFilesAction $deleteFiles,
        private readonly ProcessStepRunner $steps,
    ) {}

    public function deleteRecordFiles(RecordPurgeData $input): int
    {
        return $this->steps->run(
            'records.delete-files',
            ['tenant_id' => $input->tenantId, 'record_id' => $input->recordId, 'file_count' => count($input->files)],
            fn (): int => $this->deleteFiles->execute($input->files, ['record_id' => $input->recordId]),
        );
    }
}
