<?php

declare(strict_types=1);

use App\Actions\Tenancy\ReleaseLapsedDomainClaimsAction;
use App\Actions\Tenancy\UpdateTenantDomainAction;
use App\Actions\Tenancy\VerifyDomainClaimAction;
use App\Enums\Tenancy\DomainPointing;
use App\Models\Tenant;
use App\Support\Tenancy\DnsLookup;
use App\Support\Tenancy\OwnDomains;
use App\Support\Tenancy\PublicSiteProviders;
use App\Support\Tenancy\TenantDomainClaims;
use App\Support\Tenancy\TenantSiteSources;
use App\Support\Tenancy\WelcomeTenantResolver;
use Illuminate\Validation\ValidationException;
use Tests\Support\Doubles\StaticQueryConnection;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $this->tenant = ModelStub::make(Tenant::class, ['id' => ModelStub::ulid('tenant-acme'), 'slug' => 'acme', 'domain' => 'shop.acme.example', 'domain_verified_at' => null]);
    $this->storedDomain = 'shop.acme.example';
    $this->storedVerification = null;
    $this->connection = StaticQueryConnection::install(
        fn (string $sql, array $bindings): array => str_contains($sql, 'from "tenants"') && in_array($this->storedDomain, $bindings, true)
            ? [['id' => $this->tenant->getKey(), 'slug' => 'acme', 'domain' => $this->storedDomain, 'domain_verified_at' => $this->storedVerification]]
            : [],
        static fn (): int => 1,
    );

    $welcome = Mockery::mock(WelcomeTenantResolver::class);
    $welcome->shouldReceive('isPlatformHost')->andReturnFalse();
    $welcome->shouldReceive('subdomainOf')->andReturn('acme.nubos.test');
    $dns = Mockery::mock(DnsLookup::class);
    $dns->shouldReceive('cnameOf')->with('shop.acme.example')->andReturn('acme.nubos.test');
    $release = Mockery::mock(ReleaseLapsedDomainClaimsAction::class);
    $release->shouldReceive('execute')->andReturnTrue();

    $this->ownDomains = new OwnDomains($dns, $welcome, new TenantSiteSources([]));
    $this->claims = new TenantDomainClaims($welcome);
    $this->verify = new VerifyDomainClaimAction($this->ownDomains, new PublicSiteProviders([]), $this->claims, $release);
});

afterEach(function (): void {
    StaticQueryConnection::uninstall();
    Mockery::close();
});

it('verifies a domain only while the locked row still holds the domain that was checked', function (): void {
    $this->storedDomain = 'shop.victim.example';

    expect(fn () => $this->verify->execute($this->claims, $this->tenant, 'acme.nubos.test', null))->toThrow(ValidationException::class)
        ->and($this->connection->writtenStatements)->toBe([])
        ->and($this->tenant->domain_verified_at)->toBeNull();

    $this->storedDomain = 'shop.acme.example';
    $this->verify->execute($this->claims, $this->tenant, 'acme.nubos.test', null);

    $lock = array_last($this->connection->queries);

    expect($lock['sql'])->toEndWith('for update')
        ->and($lock['bindings'])->toContain($this->tenant->getKey(), 'shop.acme.example')
        ->and($this->connection->writtenStatements[0]['sql'])->toStartWith('update "tenants" set "domain_verified_at" = ?')
        ->and($this->tenant->domain_verified_at)->not->toBeNull();
});

it('withdraws a verification that was stored after the tenant was loaded when the domain changes', function (): void {
    (new UpdateTenantDomainAction($this->ownDomains))->execute($this->tenant, ['domain' => 'shop.victim.example']);

    [$withdrawal, $change] = $this->connection->writtenStatements;

    expect($this->connection->openedTransactions)->toBe(1)
        ->and($withdrawal['sql'])->toStartWith('update "tenants" set "domain_verified_at" = ?')
        ->and($withdrawal['bindings'])->toContain(null, $this->tenant->getKey())
        ->and($change['bindings'])->toContain('shop.victim.example');
});

it('releases a lapsed claim only while its row still holds the domain that was checked', function (): void {
    $this->storedVerification = now()->toDateTimeString();
    $ownDomains = Mockery::mock(OwnDomains::class);
    $ownDomains->shouldReceive('pointingOf')->andReturn(DomainPointing::Elsewhere);

    expect((new ReleaseLapsedDomainClaimsAction($ownDomains))->execute($this->claims, 'shop.acme.example'))->toBeTrue()
        ->and($this->connection->writtenStatements)->toHaveCount(1)
        ->and($this->connection->writtenStatements[0]['sql'])->toContain('"domain" = ?', 'where')
        ->and(array_slice($this->connection->writtenStatements[0]['bindings'], 2))->toContain($this->tenant->getKey(), 'shop.acme.example');
});
