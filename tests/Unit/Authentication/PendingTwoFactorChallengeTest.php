<?php

declare(strict_types=1);

use App\Enums\Users\UserStatus;
use App\Http\Middleware\EnsureTwoFactorChallengeIsCurrent;
use App\Models\User;
use App\Support\Sso\SsoEnforcementGate;
use App\Support\Temporal\ProcessFingerprints;
use App\Support\Users\PendingTwoFactorChallenge;
use App\Support\Users\RedirectIfTwoFactorChallenged;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Date;
use Laravel\Fortify\Contracts\RedirectsIfTwoFactorAuthenticatable;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Doubles\StaticQueryConnection;
use Tests\Support\ModelStub;
use Tests\Support\RouteShape;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

afterEach(function (): void {
    Date::setTestNow();
    StaticQueryConnection::uninstall();
    Mockery::close();
});

it('ends a pending two-factor challenge once the password, the status, the sign-on policy or the clock has moved on', function (array $changes, bool $isSsoEnforced, int $minutesLater, bool $isBound, bool $isAccepted): void {
    $attributes = [
        'id' => ModelStub::ulid('challenged'),
        'tenant_id' => ModelStub::ulid('tenant'),
        'password' => 'old-hash',
        'two_factor_secret' => 'secret',
        'status' => UserStatus::Accepted->value,
    ];

    StaticQueryConnection::install(static fn (): array => [[...$attributes, ...$changes]]);

    $config = Mockery::mock(Repository::class);
    $config->shouldReceive('get')->with('app.key')->andReturn('fingerprint-key');
    $config->shouldReceive('get')->with('fortify.two_factor_challenge_minutes')->andReturn(10);

    $enforcement = Mockery::mock(SsoEnforcementGate::class);
    $enforcement->shouldReceive('blocksLocalLogin')->andReturn($isSsoEnforced);

    $challenge = new PendingTwoFactorChallenge(new ProcessFingerprints($config), $enforcement, $config);

    $session = new Store('challenge', new ArraySessionHandler(120));
    $session->put(['login.id' => $attributes['id'], 'login.remember' => true]);

    if ($isBound) {
        $challenge->bind($session, ModelStub::make(User::class, $attributes));
    }

    Date::setTestNow(Date::now()->addMinutes($minutesLater));

    $request = Request::create('/two-factor-challenge', 'POST');
    $request->setLaravelSession($session);

    $response = (new EnsureTwoFactorChallengeIsCurrent($challenge))->handle($request, static fn (): Response => new Response('challenge'));

    expect($response->getContent() === 'challenge')->toBe($isAccepted)
        ->and($session->has('login.id'))->toBe($isAccepted)
        ->and($session->has('login.remember'))->toBe($isAccepted);
})->with([
    'unchanged account' => [[], false, 5, true, true],
    'changed password' => [['password' => 'new-hash'], false, 0, true, false],
    'blocked account' => [['status' => UserStatus::Blocked->value], false, 0, true, false],
    'enforced single sign-on' => [[], true, 0, true, false],
    'expired challenge' => [[], false, 11, true, false],
    'challenge without a marker' => [[], false, 0, false, false],
]);

it('binds every challenge when it is issued and checks it before the code form and the code submission', function (): void {
    expect(app(RedirectsIfTwoFactorAuthenticatable::class))->toBeInstanceOf(RedirectIfTwoFactorChallenged::class)
        ->and(RouteShape::named('two-factor.login')->declaredMiddleware())->toContain(EnsureTwoFactorChallengeIsCurrent::class)
        ->and(RouteShape::named('two-factor.login.store')->declaredMiddleware())->toContain(EnsureTwoFactorChallengeIsCurrent::class);
});
