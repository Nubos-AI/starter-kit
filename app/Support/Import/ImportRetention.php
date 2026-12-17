<?php

declare(strict_types=1);

namespace App\Support\Import;

use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Filesystem\Factory;

readonly class ImportRetention
{
    public function __construct(
        private Repository $config,
        private Factory $filesystems,
        private ImportReaderFactory $readerFactory,
    ) {}

    public function cutoff(): CarbonImmutable
    {
        return CarbonImmutable::now()->subDays((int) $this->config->get('engine.import.retention_days'));
    }

    /**
     * @param  list<string>  $lockedTenantIds
     * @return list<string>
     */
    public function tenantIdsWithImportFiles(array $lockedTenantIds): array
    {
        $directories = $this->filesystems->disk($this->readerFactory->uploadDisk())->directories('imports');
        $candidates = array_values(array_diff(array_map(basename(...), $directories), $lockedTenantIds));

        if ($candidates === []) {
            return [];
        }

        /** @var list<string> $tenantIds */
        $tenantIds = Tenant::query()->whereKey($candidates)->orderBy('id')->pluck('id')->all();

        return $tenantIds;
    }
}
