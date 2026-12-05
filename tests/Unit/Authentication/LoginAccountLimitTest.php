<?php

declare(strict_types=1);

use App\Support\Users\LoginAccountLimiter;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\RateLimiter as CacheRateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $config = Mockery::mock(Repository::class);
    $config->shouldReceive('get')->with('fortify.login_attempts_per_account_per_hour')->andReturn(3);
    $config->shouldReceive('get')->with('fortify.login_known_client_days')->andReturn(30);

    $this->limiter = new LoginAccountLimiter(new CacheRateLimiter(new CacheRepository(new ArrayStore)), $config);
    $this->failFrom = function (string $clientAddress, int $times): void {
        foreach (range(1, $times) as $attempt) {
            $this->limiter->reserve('owner@example.test', $clientAddress, 'email');
        }
    };
});

it('keeps the owner of an account able to sign in from a known device while strangers exhaust the hourly account limit', function (): void {
    $this->limiter->reserve('owner@example.test', '198.51.100.7', 'email');
    $this->limiter->succeeded('owner@example.test', '198.51.100.7');

    ($this->failFrom)('203.0.113.9', 3);

    $login = Request::create('/login', 'POST', ['email' => 'owner@example.test']);
    $login->server->set('REMOTE_ADDR', '203.0.113.9');
    $namedLimit = (RateLimiter::limiter('login') ?? throw new RuntimeException('login limiter is not registered'))($login);

    expect(fn () => $this->limiter->reserve('owner@example.test', '203.0.113.9', 'email'))->toThrow(ValidationException::class)
        ->and(fn () => $this->limiter->reserve('owner@example.test', '198.51.100.7', 'email'))->not->toThrow(ValidationException::class)
        ->and($namedLimit)->toBeInstanceOf(Limit::class)
        ->and($namedLimit instanceof Limit ? $namedLimit->key : null)->toBe('owner@example.test|203.0.113.9');
});

it('lets successful sign-ins hand their attempt back so they never use up the account limit', function (): void {
    foreach (range(1, 5) as $signIn) {
        $this->limiter->reserve('owner@example.test', '203.0.113.20', 'email');
        $this->limiter->succeeded('owner@example.test', "203.0.113.{$signIn}");
    }

    expect(fn () => ($this->failFrom)('192.0.2.44', 3))->not->toThrow(ValidationException::class)
        ->and(fn () => $this->limiter->reserve('owner@example.test', '192.0.2.44', 'email'))->toThrow(ValidationException::class);
});
