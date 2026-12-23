<?php

declare(strict_types=1);

namespace App\Actions\Import;

use App\Enums\Import\ImportJobStatus;
use App\Models\ImportJob;
use App\Support\Export\ExportCellSanitizer;
use App\Support\Import\ImportErrorReport;
use App\Support\Import\PreparedImportRows;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Support\Facades\Log;

class FinalizeImportAction
{
    public function __construct(
        private readonly PreparedImportRows $preparedRows,
        private readonly Factory $filesystems,
        private readonly ExportCellSanitizer $sanitizer,
    ) {}

    public function execute(string $tenantId, string $importJobId, bool $failed = false): bool
    {
        $importJob = ImportJob::query()->whereKey($importJobId)->first();

        if (!$importJob instanceof ImportJob) {
            return false;
        }

        $failed = $failed
            || $importJob->status === ImportJobStatus::Failed
            || (int) $importJob->processed_rows < (int) $importJob->total_rows;

        $errorReportPath = ImportErrorReport::persist($importJobId, $tenantId, $importJob->source_disk, $this->sanitizer)
            ?? $importJob->error_report_path;

        $importJob->forceFill([
            'status' => $failed ? ImportJobStatus::Failed : ImportJobStatus::Completed,
            'error_report_path' => $errorReportPath,
            'finished_at' => now(),
        ])->save();

        $this->preparedRows->delete($importJob);
        $this->deleteSource($importJob);

        return !$failed;
    }

    private function deleteSource(ImportJob $importJob): void
    {
        $isUsedByAnotherRun = ImportJob::query()
            ->where('source_path', $importJob->source_path)
            ->whereKeyNot($importJob->getKey())
            ->whereIn('status', ImportJobStatus::unfinished())
            ->exists();

        if ($isUsedByAnotherRun || $this->filesystems->disk($importJob->source_disk)->delete($importJob->source_path)) {
            return;
        }

        Log::warning('The source file of a finished import could not be deleted; the import purge removes it later.', [
            'tenant_id' => $importJob->tenant_id,
            'import_job_id' => (string) $importJob->getKey(),
        ]);
    }
}
