<?php

declare(strict_types=1);

use App\Exceptions\Scim\ScimException;
use App\Http\Middleware\Scim\AuthenticateScimToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Doubles\StaticQueryConnection;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    StaticQueryConnection::install(static fn (): array => []);
    $this->logged = [];
    Log::listen(function ($message): void {
        $this->logged[] = $message->context;
    });
});

afterEach(function (): void {
    StaticQueryConnection::uninstall();
});

it('logs an unknown scim token with a shortened address only, never the full client ip', function (string $clientIp, string $logged): void {
    $prefix = (string) config('sso.scim.token_prefix');
    $request = Request::create('/scim/v2/Users', 'GET', server: ['REMOTE_ADDR' => $clientIp, 'HTTP_AUTHORIZATION' => "Bearer {$prefix}unknown"]);

    expect(fn (): Response => app(AuthenticateScimToken::class)->handle($request, static fn (): Response => new Response))->toThrow(ScimException::class)
        ->and($this->logged)->toBe([['ip' => $logged]]);
})->with([
    'ipv4' => ['203.0.113.57', '203.0.113.0'],
    'ipv6' => ['2001:db8:85a3:8d3:1319:8a2e:370:7348', '2001:db8:85a3:8d3::'],
]);
