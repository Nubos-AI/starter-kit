<?php

declare(strict_types=1);

use App\Http\Middleware\SetFramingHeaders;
use App\Support\Tenancy\WelcomeTenantResolver;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

it('pins the subdomains to https only on a platform host, never on a customer domain', function (): void {
    $config = Mockery::mock(Repository::class);
    $config->shouldReceive('get')->with('security.frame_embeddable_routes')->andReturn([]);
    $resolver = Mockery::mock(WelcomeTenantResolver::class);
    $resolver->shouldReceive('isPlatformHost')->andReturnUsing(static fn (string $host): bool => str_ends_with($host, 'nubos.test'));
    $resolver->shouldReceive('isPlatformRoot')->andReturnUsing(static fn (string $host): bool => $host === 'console.nubos.app');
    $middleware = new SetFramingHeaders($resolver, $config);
    $hstsOf = static fn (string $url): ?string => $middleware
        ->handle(Request::create($url), static fn (): Response => new Response)
        ->headers
        ->get('Strict-Transport-Security');

    expect($hstsOf('https://kunde.example/'))->toBe('max-age=31536000')
        ->and($hstsOf('https://shop.kunde.example/'))->toBe('max-age=31536000')
        ->and($hstsOf('https://acme.nubos.test/'))->toBe('max-age=31536000; includeSubDomains')
        ->and($hstsOf('https://console.nubos.app/'))->toBe('max-age=31536000; includeSubDomains')
        ->and($hstsOf('http://kunde.example/'))->toBeNull();
});
