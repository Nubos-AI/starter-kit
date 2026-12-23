<?php

declare(strict_types=1);

use App\Actions\Users\AuthenticatePasswordLoginAction;
use App\Actions\Users\RequestEmailVerificationAction;
use App\Enums\Users\UserStatus;
use App\Http\Controllers\Users\EmailVerificationRequestsController;
use App\Http\Controllers\Users\EmailVerificationsController;
use App\Http\Middleware\EnsureVerificationLinkIsValid;
use App\Models\User;
use App\Support\Sso\SsoEnforcementGate;
use App\Support\Users\LoginAccountLimiter;
use App\Support\Users\RegisteredEmailDirectory;
use App\Support\Users\UnverifiedRegistrationDirectory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Doubles\StaticQueryConnection;
use Tests\Support\ModelStub;
use Tests\Support\RouteShape;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $this->account = static fn (array $attributes = []): User => ModelStub::make(User::class, [
        'id' => ModelStub::ulid('registrant'),
        'tenant_id' => ModelStub::ulid('tenant'),
        'email' => 'newcomer@example.test',
        'password' => 'stored-hash',
        'status' => UserStatus::Accepted->value,
        'is_service' => false,
        'invited_by_id' => null,
        'email_verified_at' => null,
        ...$attributes,
    ]);

    $this->directoryWith = static function (?User $account): RegisteredEmailDirectory {
        $directory = Mockery::mock(RegisteredEmailDirectory::class);
        $directory->shouldReceive('signInAccountFor', 'accountFor')->andReturn($account);
        $directory->shouldReceive('signInAccountByKeyOrFail')->andReturn($account);

        return $directory;
    };
});

afterEach(function (): void {
    StaticQueryConnection::uninstall();
    Mockery::close();
});

it('refuses the password of a self-registered account until its address is confirmed and keeps everybody else signed in', function (): void {
    $signsIn = function (User $account): bool {
        $limiter = Mockery::mock(LoginAccountLimiter::class);
        $limiter->shouldReceive('reserve', 'succeeded');
        $limiter->shouldReceive('accountKey')->andReturn('account-key');

        $enforcement = Mockery::mock(SsoEnforcementGate::class);
        $enforcement->shouldReceive('blocksLocalLogin')->andReturnFalse();

        $hasher = Mockery::mock(Hasher::class);
        $hasher->shouldReceive('check')->andReturnTrue();

        $action = new AuthenticatePasswordLoginAction($limiter, ($this->directoryWith)($account), $enforcement, $hasher, new UnverifiedRegistrationDirectory);

        return $action->execute('email', $account->email, 'registered-password', '203.0.113.9') === $account;
    };

    expect($signsIn(($this->account)()))->toBeFalse()
        ->and($signsIn(($this->account)(['email_verified_at' => '2026-12-01 10:00:00'])))->toBeTrue()
        ->and($signsIn(($this->account)(['invited_by_id' => ModelStub::ulid('inviter')])))->toBeTrue();
});

it('confirms the address through the mailed link without a session, only on submit with the registration password and only for the address the link was issued for', function (): void {
    $connection = StaticQueryConnection::install(static fn (): array => [], static fn (): int => 1);
    $account = ($this->account)();
    $hasher = Mockery::mock(Hasher::class);
    $hasher->shouldReceive('check')->andReturnUsing(static fn (string $password, string $hash): bool => $password === 'registered-password' && $hash === 'stored-hash');
    app()->instance(Hasher::class, $hasher);
    app()->instance(RegisteredEmailDirectory::class, ($this->directoryWith)($account));
    $controller = app(EmailVerificationsController::class);
    $request = Request::create('/email/verify', 'POST', ['password' => 'registered-password']);

    expect(fn () => $controller->store($request, (string) $account->getKey(), sha1('former@example.test')))->toThrow(AuthorizationException::class)
        ->and($connection->writtenSqlOf('users'))->toBe([]);

    $controller->show($request, (string) $account->getKey(), sha1('newcomer@example.test'));

    expect($account->hasVerifiedEmail())->toBeFalse()
        ->and(fn () => $controller->store(Request::create('/email/verify', 'POST', ['password' => 'attacker-password']), (string) $account->getKey(), sha1('newcomer@example.test')))->toThrow(ValidationException::class)
        ->and($account->hasVerifiedEmail())->toBeFalse();

    $response = $controller->store($request, (string) $account->getKey(), sha1('newcomer@example.test'));

    expect($account->hasVerifiedEmail())->toBeTrue()
        ->and($response->getTargetUrl())->toBe(route('login'));

    foreach (['verification.verify', 'verification.confirm'] as $routeName) {
        $middleware = RouteShape::named($routeName)->declaredMiddleware();

        expect($middleware)->toContain(EnsureVerificationLinkIsValid::class)
            ->and($middleware)->toContain('throttle:verification')
            ->and($middleware)->not->toContain('auth:web');
    }
});

it('lets only an intact verification link through and leads an expired or altered one to the request for a new link', function (): void {
    $answerFor = static function (bool $isIntact): Response {
        $urls = Mockery::mock(UrlGenerator::class);
        $urls->shouldReceive('hasValidRelativeSignature')->once()->andReturn($isIntact);

        $request = Request::create('/email/verify', 'POST');
        $request->setRouteResolver(static fn (): Route => (new Route(['POST'], '/email/verify', static fn (): null => null))->bind($request));

        return (new EnsureVerificationLinkIsValid($urls))->handle($request, static fn (): Response => new Response('confirmed'));
    };

    $refused = $answerFor(false);

    expect($answerFor(true)->getContent())->toBe('confirmed')
        ->and($refused->isRedirect(route('verification.request')))->toBeTrue();
});

it('answers a request for a new verification mail identically for every address and mails only an unconfirmed self-registration', function (): void {
    Notification::fake();

    $answerFor = function (?User $account): array {
        $controller = new EmailVerificationRequestsController(new RequestEmailVerificationAction(($this->directoryWith)($account), new UnverifiedRegistrationDirectory));
        $response = $controller->store(Request::create('/email/verification-request', 'POST', ['email' => 'newcomer@example.test']));

        return [$response->getStatusCode(), $response->getTargetUrl(), $response->getSession()?->get('status')];
    };

    $unconfirmed = ($this->account)();
    $confirmed = ($this->account)(['id' => ModelStub::ulid('confirmed'), 'email_verified_at' => '2026-12-01 10:00:00']);
    $invited = ($this->account)(['id' => ModelStub::ulid('invited'), 'status' => UserStatus::Invited->value, 'invited_by_id' => ModelStub::ulid('inviter')]);

    $answer = $answerFor(null);

    expect($answer[2])->toBeString()
        ->and($answerFor($unconfirmed))->toBe($answer)
        ->and($answerFor($confirmed))->toBe($answer)
        ->and($answerFor($invited))->toBe($answer);

    Notification::assertSentTo($unconfirmed, VerifyEmail::class);
    Notification::assertNotSentTo([$confirmed, $invited], VerifyEmail::class);
});
