<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class PruneOutboxEvents extends Command
{
    protected $signature = 'outbox:prune {--days= : Retention window in days (defaults to config engine.outbox.retention_days / 90)} {--chunk= : Rows deleted per batch (defaults to config engine.outbox.prune_chunk_size / 1000)}';

    protected $description = 'Delete published or given-up outbox_events older than the configured retention window in bounded batches';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?? config('engine.outbox.retention_days', 90));
        $chunk = max(1, (int) ($this->option('chunk') ?? config('engine.outbox.prune_chunk_size', 1000)));
        $cutoff = CarbonImmutable::now()->subDays($days);

        $deleted = 0;

        do {
            $batch = $this->expiredRows($cutoff, $chunk)->delete();

            $deleted += $batch;
        } while ($batch > 0);

        $this->info("Outbox retention complete — {$deleted} row(s) deleted (cutoff {$cutoff->toDateTimeString()}).");

        return self::SUCCESS;
    }

    public function expiredRows(CarbonImmutable $cutoff, int $chunk): Builder
    {
        return DB::table('outbox_events')
            ->whereIn('id', static function (Builder $query) use ($cutoff, $chunk): void {
                $query->select('id')
                    ->from('outbox_events')
                    ->where(
                        static fn (Builder $settled): Builder => $settled
                            ->where('published_at', '<', $cutoff)
                            ->orWhere('failed_at', '<', $cutoff),
                    )
                    ->limit($chunk);
            });
    }
}
