<?php

declare(strict_types=1);

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\RouteShape;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

it('keeps colleagues behind one address from using up each other\'s sign-in attempts', function (): void {
    $limitsOf = static function (string $routeName, mixed $email): array {
        $route = RouteShape::named($routeName);
        $request = $route->request($route->uri(), $route->methods()[0], ['email' => $email]);
        $request->server->set('REMOTE_ADDR', '203.0.113.9');
        $throttle = collect($route->declaredMiddleware())->first(static fn (string $middleware): bool => str_starts_with($middleware, 'throttle:'));
        $limiter = RateLimiter::limiter(substr((string) $throttle, strlen('throttle:'))) ?? throw new RuntimeException("{$routeName} has no named limiter");

        return array_map(static fn (Limit $limit): string => "{$throttle}|{$limit->key}", Arr::wrap($limiter($request)));
    };

    $first = $limitsOf('login.identify', 'first@company.test');
    $second = $limitsOf('login.identify', 'second@company.test');

    expect($first)->toHaveCount(2)
        ->and(array_intersect($first, $second))->toHaveCount(1)
        ->and(array_intersect($first, $limitsOf('sso.redirect', 'first@company.test')))->toBe([])
        ->and(array_intersect($limitsOf('sso.redirect', 'first@company.test'), $limitsOf('sso.callback', 'first@company.test')))->toBe([])
        ->and($limitsOf('login.identify', ['not a text']))->toHaveCount(2)
        ->and($limitsOf('register.store', ['not a text']))->toHaveCount(2);
});
