<?php

declare(strict_types=1);

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

it('caps two-factor code attempts per challenged account per hour on top of the per-minute window', function (): void {
    $challengedUser = ModelStub::ulid('two-factor-challenged-user');
    $session = new Store('two-factor-probe', new ArraySessionHandler(120));
    $session->put('login.id', $challengedUser);
    $request = Request::create('/two-factor-challenge', 'POST');
    $request->setLaravelSession($session);

    $limiter = RateLimiter::limiter('two-factor') ?? throw new RuntimeException('two-factor limiter is not registered');
    $limits = (array) $limiter($request);

    expect($limits)->toHaveCount(2)
        ->and($limits[0])->toBeInstanceOf(Limit::class)
        ->and($limits[0]->key)->toBe($challengedUser)
        ->and($limits[0]->decaySeconds)->toBe(60)
        ->and($limits[1])->toBeInstanceOf(Limit::class)
        ->and($limits[1]->key)->toBe("two-factor-account:{$challengedUser}")
        ->and($limits[1]->decaySeconds)->toBe(3600);
});
