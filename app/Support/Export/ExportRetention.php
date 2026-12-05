<?php

declare(strict_types=1);

namespace App\Support\Export;

use App\Models\ExportJob;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Builder;

readonly class ExportRetention
{
    public function __construct(private Repository $config) {}

    public function cutoff(): CarbonImmutable
    {
        return CarbonImmutable::now()->subDays((int) $this->config->get('engine.bulk.export_retention_days'));
    }

    /**
     * @param  list<string>  $lockedTenantIds
     * @return list<string>
     */
    public function tenantIdsWithExpiredExports(array $lockedTenantIds): array
    {
        /** @var list<string> $tenantIds */
        $tenantIds = ExportJob::query()
            ->withoutGlobalScopes()
            ->where('created_at', '<', $this->cutoff())
            ->when(
                $lockedTenantIds !== [],
                static fn (Builder $exportJobs): Builder => $exportJobs->whereNotIn('tenant_id', $lockedTenantIds),
            )
            ->distinct()
            ->orderBy('tenant_id')
            ->pluck('tenant_id')
            ->all();

        return $tenantIds;
    }

    public function isExpired(ExportJob $exportJob): bool
    {
        return $exportJob->created_at === null || $exportJob->created_at->lessThan($this->cutoff());
    }
}
