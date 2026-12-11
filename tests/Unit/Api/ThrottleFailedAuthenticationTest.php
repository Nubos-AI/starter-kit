<?php

declare(strict_types=1);

use App\Http\Middleware\Api\ThrottleFailedAuthentication;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    Log::spy();

    $config = Mockery::mock(Repository::class);
    $config->shouldReceive('get')->with('api.rate_limit.failedAuthenticationsPerMinute')->andReturn(2);

    $this->middleware = new ThrottleFailedAuthentication(new RateLimiter(new CacheRepository(new ArrayStore)), $config);
    $this->authenticated = 0;

    $this->send = function (int $status): Response {
        $request = Request::create('/api/v1/records', 'GET', server: ['REMOTE_ADDR' => '203.0.113.7']);

        return $this->middleware->handle($request, function () use ($status): Response {
            $this->authenticated++;

            return new Response('', $status);
        }, 'api');
    };
});

it('refuses a throttled address before its credential is checked, so a valid token cannot be told apart from a wrong one', function (): void {
    expect(($this->send)(200)->getStatusCode())->toBe(200)
        ->and(($this->send)(401)->getStatusCode())->toBe(401)
        ->and(($this->send)(401)->getStatusCode())->toBe(401)
        ->and($this->authenticated)->toBe(3);

    expect(fn (): Response => ($this->send)(200))->toThrow(ThrottleRequestsException::class)
        ->and($this->authenticated)->toBe(3);
});
