<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Retention\ApplyRetentionAction;
use App\Exceptions\Retention\RetentionModeUnsupportedException;
use App\Models\RetentionRun;
use App\Models\Tenant;
use App\Support\Retention\RetentionCategories;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;

class ApplyRetentionRules extends Command
{
    protected $signature = 'retention:apply {--dry-run : Count what the rules would process without changing a record} {--category=* : Only these retention categories} {--tenant= : Only this tenant}';

    protected $description = 'Apply the approved retention rules of every tenant, or report their effect as a dry run';

    public function handle(ApplyRetentionAction $apply, RetentionCategories $categories): int
    {
        $isDryRun = (bool) $this->option('dry-run');
        $tenantOption = $this->option('tenant');
        $selected = array_values(array_filter(array_map('strval', (array) $this->option('category'))));
        $failed = false;

        $tenants = Tenant::query()->when(is_string($tenantOption) && $tenantOption !== '', static fn ($query) => $query->whereKey($tenantOption))->orderBy('id')->cursor();

        foreach ($tenants as $tenant) {
            TenantContext::withTenantId((string) $tenant->getKey(), function () use ($apply, $categories, $selected, $isDryRun, $tenant, &$failed): void {
                foreach ($categories->select($selected) as $category) {
                    try {
                        $run = $apply->execute($category, $isDryRun);
                    } catch (RetentionModeUnsupportedException $exception) {
                        $failed = true;
                        $this->error("{$tenant->getKey()} {$category->key()}: {$exception->getMessage()}");

                        continue;
                    }

                    $this->line($run instanceof RetentionRun
                        ? "{$tenant->getKey()} {$category->key()}: {$run->mode->value} matched {$run->matched_count}, held {$run->held_count}, processed {$run->processed_count}, failed {$run->failed_count}".($isDryRun ? ' (dry run)' : '')
                        : "{$tenant->getKey()} {$category->key()}: no approved rule");
                }
            });
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
