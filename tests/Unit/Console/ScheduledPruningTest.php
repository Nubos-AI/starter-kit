<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

it('clears expired password reset tokens every day so a reset link does not outlive its purpose in the database', function (): void {
    $this->app->make(Kernel::class)->bootstrap();

    $resets = collect($this->app->make(Schedule::class)->events())
        ->filter(static fn (Event $event): bool => str_contains((string) $event->command, 'auth:clear-resets'))
        ->values();

    expect($resets)->toHaveCount(1)
        ->and($resets[0]->expression)->toBe('15 3 * * *');
});
