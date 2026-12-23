<?php

declare(strict_types=1);

namespace App\Actions\Export;

use App\Models\ExportJob;
use App\Support\Export\ExportRetention;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;

class PurgeExpiredExportsAction
{
    public function __construct(
        private readonly Repository $config,
        private readonly Factory $filesystems,
        private readonly ExportRetention $retention,
    ) {}

    public function execute(string $tenantId): int
    {
        $disk = $this->filesystems->disk((string) $this->config->get('engine.bulk.export_disk', $this->config->get('filesystems.default')));
        $deleted = 0;
        $kept = 0;

        ExportJob::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('created_at', '<', $this->retention->cutoff())
            ->select(['id', 'tenant_id', 'result_path'])
            ->chunkById(
                (int) $this->config->get('engine.bulk.export_purge_chunk_size'),
                function (Collection $exportJobs) use ($tenantId, $disk, &$deleted, &$kept): void {
                    $removed = $this->purgeChunk($tenantId, $disk, $exportJobs);

                    $deleted += $removed;
                    $kept += $exportJobs->count() - $removed;
                },
            );

        if ($kept > 0) {
            Log::warning('Expired export files could not be deleted; their export jobs are kept for the next purge.', ['tenant_id' => $tenantId, 'kept' => $kept]);
        }

        Log::info('Expired exports purged.', ['tenant_id' => $tenantId, 'deleted' => $deleted, 'kept' => $kept]);

        return $deleted;
    }

    /**
     * @param  Collection<int, ExportJob>  $exportJobs
     */
    private function purgeChunk(string $tenantId, Filesystem $disk, Collection $exportJobs): int
    {
        $removable = $exportJobs->filter(static fn (ExportJob $exportJob): bool => $exportJob->result_path === null || $disk->delete($exportJob->result_path));

        if ($removable->isEmpty()) {
            return 0;
        }

        return (int) ExportJob::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereKey($removable->modelKeys())
            ->delete();
    }
}
