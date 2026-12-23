<?php

declare(strict_types=1);

namespace App\Actions\Retention;

use App\Contracts\Retention\RetentionCategoryInterface;
use App\Exceptions\Retention\RetentionModeUnsupportedException;
use App\Models\RetentionRun;
use App\Support\Retention\RetentionLegalHolds;
use App\Support\Retention\RetentionRules;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ApplyRetentionAction
{
    public function __construct(
        protected readonly RetentionRules $rules,
        protected readonly RetentionLegalHolds $holds,
    ) {}

    public function execute(RetentionCategoryInterface $category, bool $isDryRun): ?RetentionRun
    {
        $rule = $this->rules->for($category->key());

        if ($rule->retainDays === null || (!$rule->isEnabled && !$isDryRun)) {
            return null;
        }

        if (!in_array($rule->mode, $category->modes(), true)) {
            throw RetentionModeUnsupportedException::for($category->key(), $rule->mode);
        }

        $startedAt = now();
        $cutoff = $startedAt->copy()->subDays($rule->retainDays);
        $batchSize = max(1, (int) config('retention.batch_size'));
        $counts = ['matched_count' => 0, 'held_count' => 0, 'processed_count' => 0, 'failed_count' => 0];
        $afterKey = null;

        do {
            $keys = $category->expiredKeys($cutoff, $afterKey, $batchSize);

            if ($keys === []) {
                break;
            }

            $afterKey = $keys[array_key_last($keys)];
            $held = $this->holds->heldAmong($category->key(), $category->subjectType(), $keys);
            $eligible = array_values(array_diff($keys, $held));
            $counts['matched_count'] += count($keys);
            $counts['held_count'] += count($held);

            if ($isDryRun || $eligible === []) {
                continue;
            }

            try {
                DB::transaction(static fn () => $category->apply($rule->mode, $eligible));

                $counts['processed_count'] += count($eligible);
            } catch (Throwable $exception) {
                $counts['failed_count'] += count($eligible);

                Log::error('Retention batch failed.', [
                    'tenant_id' => TenantContext::currentId(),
                    'category' => $category->key(),
                    'mode' => $rule->mode->value,
                    'records' => count($eligible),
                    'exception' => $exception::class,
                ]);
            }
        } while (count($keys) === $batchSize);

        $run = RetentionRun::query()->create([
            'tenant_id' => TenantContext::currentId(),
            'category' => $category->key(),
            'mode' => $rule->mode,
            'is_dry_run' => $isDryRun,
            ...$counts,
            'cutoff_at' => $cutoff,
            'started_at' => $startedAt,
            'finished_at' => now(),
        ]);

        Log::info('Retention run finished.', [
            'tenant_id' => $run->tenant_id,
            'category' => $run->category,
            'mode' => $rule->mode->value,
            'is_dry_run' => $isDryRun,
            ...$counts,
        ]);

        return $run;
    }
}
