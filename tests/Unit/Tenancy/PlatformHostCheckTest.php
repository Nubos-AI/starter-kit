<?php

declare(strict_types=1);

use App\Http\Middleware\TrustPlatformHosts;
use App\Support\Tenancy\WelcomeTenantResolver;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

it('refuses a foreign host when a served app runs with the testing environment and skips the check only for the test runner itself', function (): void {
    Log::spy();

    $config = Mockery::mock(Repository::class);
    $config->shouldReceive('get')->with('security.trusted_hosts')->andReturn([]);
    $config->shouldReceive('get')->with('app.url')->andReturn('https://nubos.test');
    $config->shouldReceive('get')->with('tenancy.welcome.base_domain')->andReturn('');
    $resolver = Mockery::mock(WelcomeTenantResolver::class);
    $resolver->shouldReceive('isCertifiable')->andReturnFalse();
    $statusFor = static function (bool $isConsole) use ($config, $resolver): int {
        $application = Mockery::mock(Application::class);
        $application->shouldReceive('environment')->with('local')->andReturnFalse();
        $application->shouldReceive('runningUnitTests')->andReturnTrue();
        $application->shouldReceive('runningInConsole')->andReturn($isConsole);

        return (new TrustPlatformHosts($application, $resolver, $config))
            ->handle(Request::create('https://attacker.example/'), static fn (): Response => new Response)
            ->getStatusCode();
    };

    expect($statusFor(false))->toBe(Response::HTTP_BAD_REQUEST)
        ->and($statusFor(true))->toBe(Response::HTTP_OK);
});
