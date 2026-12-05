<?php

declare(strict_types=1);

use App\Support\Webhooks\SsrfGuard;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

it('pins a fully qualified host with a trailing dot under the same name it validated, so curl never resolves it again', function (): void {
    $guard = new SsrfGuard(static fn (string $host): array => ['93.184.216.34']);

    expect($guard->assertWebhookTargetAllowed('https://rebind.attacker.example.'))->toBe('93.184.216.34')
        ->and($guard->resolveEntriesFor('https://rebind.attacker.example./inbox', '93.184.216.34'))
        ->toBe(['rebind.attacker.example:443:93.184.216.34'])
        ->and($guard->resolveEntriesFor('https://93.184.216.34./inbox', '93.184.216.34'))->toBe([]);
});
