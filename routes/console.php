<?php

declare(strict_types=1);

use App\Console\Commands\ApplyRetentionRules;
use App\Console\Commands\PruneAuditEntries;
use App\Console\Commands\PruneIdempotencyKeys;
use App\Console\Commands\PruneOutboxEvents;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command(PruneAuditEntries::class)->monthlyOn(1, '03:00');
Schedule::command(PruneIdempotencyKeys::class)->hourly()->withoutOverlapping();
Schedule::command(PruneOutboxEvents::class)->dailyAt('03:30')->withoutOverlapping();
Schedule::command('auth:clear-resets')->dailyAt('03:15')->withoutOverlapping();
Schedule::command(ApplyRetentionRules::class)->dailyAt('04:00')->withoutOverlapping();
