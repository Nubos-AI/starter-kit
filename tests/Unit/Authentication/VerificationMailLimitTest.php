<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\ModelStub;
use Tests\Support\RouteShape;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

it('caps verification mails per address and hour for signed-in and anonymous requests alike, but never the use of a mailed link', function (): void {
    $limiter = RateLimiter::limiter('verification') ?? throw new RuntimeException('verification limiter is not registered');

    $hourlyKeysOf = static function (string $routeName, array $input, ?User $user) use ($limiter): array {
        $request = Request::create('/probe', 'POST', $input);
        $request->setUserResolver(static fn (): ?User => $user);
        $request->setRouteResolver(static fn (): Route => (new Route(['POST'], '/probe', static fn (): null => null))->name($routeName));

        return collect((array) $limiter($request))
            ->filter(static fn (Limit $limit): bool => $limit->decaySeconds === 3600)
            ->pluck('key')
            ->values()
            ->all();
    };

    $registrant = ModelStub::make(User::class, ['id' => ModelStub::ulid('registrant'), 'email' => 'victim@example.test']);

    $signedIn = $hourlyKeysOf('verification.send', [], $registrant);
    $anonymous = $hourlyKeysOf('verification.request.send', ['email' => ' Victim@Example.test '], null);

    expect($signedIn)->toHaveCount(1)
        ->and($anonymous)->toBe($signedIn)
        ->and($hourlyKeysOf('verification.verify', [], $registrant))->toBe([])
        ->and($hourlyKeysOf('verification.request.send', ['email' => ['no text']], null))->toHaveCount(1)
        ->and(RouteShape::named('verification.send')->declaredMiddleware())->toContain('throttle:verification')
        ->and(RouteShape::named('verification.request.send')->declaredMiddleware())->toContain('throttle:verification');
});
