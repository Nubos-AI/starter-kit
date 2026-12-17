<?php

declare(strict_types=1);

use App\Actions\Users\AuthenticatePasswordLoginAction;
use App\Enums\Users\UserStatus;
use App\Models\User;
use App\Support\Sso\SsoEnforcementGate;
use App\Support\Users\LoginAccountLimiter;
use App\Support\Users\RegisteredEmailDirectory;
use App\Support\Users\UnverifiedRegistrationDirectory;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\RateLimiter as CacheRateLimiter;
use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Support\Facades\Log;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

it('answers a password login for an account under enforced single sign-on identically whether the password is right or wrong', function (): void {
    $refusals = [];
    Log::shouldReceive('info')->andReturnUsing(function (string $message, array $context = []) use (&$refusals): void {
        if ($message === 'A password login was refused.') {
            $refusals[] = $context;
        }
    });

    $config = Mockery::mock(Repository::class);
    $config->shouldReceive('get')->with('fortify.login_attempts_per_account_per_hour')->andReturn(100);

    $limiter = Mockery::mock(LoginAccountLimiter::class, [new CacheRateLimiter(new CacheRepository(new ArrayStore)), $config])->makePartial();
    $limiter->shouldNotReceive('succeeded');

    $user = ModelStub::make(User::class, [
        'tenant_id' => ModelStub::ulid('tenant'),
        'email' => 'owner@example.test',
        'password' => 'stored-hash',
        'status' => UserStatus::Accepted->value,
        'is_service' => false,
    ]);

    $accounts = Mockery::mock(RegisteredEmailDirectory::class);
    $accounts->shouldReceive('signInAccountFor')->with('email', 'owner@example.test')->andReturn($user);

    $enforcement = Mockery::mock(SsoEnforcementGate::class);
    $enforcement->shouldReceive('blocksLocalLogin')->with($user)->andReturn(true);

    $hasher = Mockery::mock(Hasher::class);
    $hasher->shouldReceive('check')->with('correct-password', 'stored-hash')->andReturn(true);
    $hasher->shouldReceive('check')->with('wrong-password', 'stored-hash')->andReturn(false);

    $action = new AuthenticatePasswordLoginAction($limiter, $accounts, $enforcement, $hasher, new UnverifiedRegistrationDirectory);
    $attempt = static function (string $password) use ($action): string {
        try {
            return var_export($action->execute('email', 'owner@example.test', $password, '203.0.113.9'), true);
        } catch (Throwable $refusal) {
            return $refusal::class;
        }
    };

    $withCorrectPassword = $attempt('correct-password');
    $withWrongPassword = $attempt('wrong-password');

    expect($withCorrectPassword)->toBe('NULL')
        ->and($withWrongPassword)->toBe('NULL')
        ->and($refusals)->toHaveCount(2)
        ->and(array_column($refusals, 'account_key'))->each->toBe($limiter->accountKey('owner@example.test'))
        ->and(array_column($refusals, 'reason'))->each->toBe('sso_enforced')
        ->and(collect($refusals)->flatMap(fn (array $context): array => array_keys($context))->intersect(['email', 'password', 'login'])->all())->toBe([]);
});
