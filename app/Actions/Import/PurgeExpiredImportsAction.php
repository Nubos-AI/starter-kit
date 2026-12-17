<?php

declare(strict_types=1);

namespace App\Actions\Import;

use App\Enums\Import\ImportJobStatus;
use App\Models\ImportJob;
use App\Support\Import\ImportReaderFactory;
use App\Support\Import\ImportRetention;
use App\Support\Import\PreparedImportRows;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PurgeExpiredImportsAction
{
    public function __construct(
        private readonly Repository $config,
        private readonly Factory $filesystems,
        private readonly ImportReaderFactory $readerFactory,
        private readonly PreparedImportRows $preparedRows,
        private readonly ImportRetention $retention,
    ) {}

    public function execute(string $tenantId): int
    {
        $disk = $this->filesystems->disk($this->readerFactory->uploadDisk());
        $expired = $this->expiredFiles($tenantId, $disk);
        $deleted = 0;

        foreach (array_chunk($expired, max(1, (int) $this->config->get('engine.import.purge_chunk_size'))) as $paths) {
            $this->unlinkErrorReports($tenantId, $paths);

            $deleted += count(array_filter($paths, static fn (string $path): bool => $disk->delete($path)));
        }

        $kept = count($expired) - $deleted;

        if ($kept > 0) {
            Log::warning('Expired import files could not be deleted; they are kept for the next purge.', ['tenant_id' => $tenantId, 'kept' => $kept]);
        }

        return $deleted;
    }

    /**
     * @return list<string>
     */
    private function expiredFiles(string $tenantId, Filesystem $disk): array
    {
        $cutoff = $this->retention->cutoff();
        $inUse = $this->pathsInUse($tenantId, $cutoff);

        return array_values(array_filter(
            $disk->allFiles("imports/{$tenantId}"),
            static fn (string $path): bool => !Str::startsWith($path, $inUse) && $disk->lastModified($path) < $cutoff->getTimestamp(),
        ));
    }

    /**
     * @return list<string>
     */
    private function pathsInUse(string $tenantId, CarbonImmutable $cutoff): array
    {
        $paths = [];

        $importJobs = ImportJob::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('status', ImportJobStatus::unfinished())
            ->where('updated_at', '>=', $cutoff)
            ->get(['id', 'tenant_id', 'user_id', 'source_path']);

        foreach ($importJobs as $importJob) {
            $paths[] = $importJob->source_path;
            $paths[] = "{$this->preparedRows->directory($importJob)}/";
        }

        return $paths;
    }

    /**
     * @param  list<string>  $paths
     */
    private function unlinkErrorReports(string $tenantId, array $paths): void
    {
        ImportJob::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('error_report_path', $paths)
            ->update(['error_report_path' => null]);
    }
}
