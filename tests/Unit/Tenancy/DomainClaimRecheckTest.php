<?php

declare(strict_types=1);

use App\Actions\Tenancy\RecheckDomainClaimAction;
use App\Enums\Tenancy\DomainClaimRecheckOutcome;
use App\Enums\Tenancy\DomainPointing;
use App\Models\Tenant;
use App\Support\Tenancy\DomainClaimHolders;
use App\Support\Tenancy\OwnDomains;
use App\Support\Tenancy\TenantDomainClaims;
use App\Support\Tenancy\WelcomeTenantResolver;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Tests\Support\Doubles\StaticQueryConnection;
use Tests\Support\ModelStub;
use Tests\Support\QueryShape;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $this->tenantId = ModelStub::ulid('tenant-acme');
    $this->connection = StaticQueryConnection::install(
        fn (string $sql): array => str_contains($sql, 'from "tenants"')
            ? [['id' => $this->tenantId, 'slug' => 'acme', 'name' => 'Acme', 'domain' => 'shop.acme.example', 'domain_verified_at' => '2026-11-01 10:00:00']]
            : [],
        static fn (string $sql, array $bindings): never => throw new QueryException('static', $sql, $bindings, new RuntimeException('write refused')),
    );
    $welcome = Mockery::mock(WelcomeTenantResolver::class);
    $welcome->shouldReceive('subdomainOf')->with(Mockery::type(Tenant::class))->andReturn('acme.nubos.test');
    $this->holders = Mockery::mock(DomainClaimHolders::class);
    $this->holders->shouldReceive('byKey')->with(OwnDomains::$tenantSiteKey)->andReturn(new TenantDomainClaims($welcome));
    $this->recheck = function (Closure $pointing): DomainClaimRecheckOutcome {
        $ownDomains = Mockery::mock(OwnDomains::class);
        $ownDomains->shouldReceive('pointingOf')->once()->with('shop.acme.example', 'acme.nubos.test', $this->tenantId, Mockery::type('array'))->andReturnUsing($pointing);

        return (new RecheckDomainClaimAction($this->holders, $ownDomains))->execute(OwnDomains::$tenantSiteKey, $this->tenantId, $this->tenantId);
    };
});

afterEach(function (): void {
    StaticQueryConnection::uninstall();
    Mockery::close();
});

it('withdraws the verification of an own domain that no longer points at the platform only for that tenant and domain, and keeps it while it points or cannot be resolved', function (): void {
    $revocation = QueryShape::attemptedBy(fn (): DomainClaimRecheckOutcome => ($this->recheck)(static fn (): DomainPointing => DomainPointing::Elsewhere));
    $confirmed = ($this->recheck)(static fn (): DomainPointing => DomainPointing::Pointing);
    $unresolved = ($this->recheck)(static fn (): never => throw ValidationException::withMessages(['domain' => 'dns unavailable']));

    expect($revocation)->toBeInstanceOf(QueryShape::class)
        ->and($revocation->sql)->toStartWith('update "tenants" set "domain_verified_at" = ?')
        ->and($revocation->isKeyedTo('tenants', $this->tenantId))->toBeTrue()
        ->and($revocation->hasConjunctiveCondition('tenants', 'domain'))->toBeTrue()
        ->and($revocation->hasBinding('shop.acme.example'))->toBeTrue()
        ->and($revocation->bindings[0])->toBeNull()
        ->and($confirmed)->toBe(DomainClaimRecheckOutcome::Confirmed)
        ->and($unresolved)->toBe(DomainClaimRecheckOutcome::Unresolved)
        ->and($this->connection->writtenStatements)->toHaveCount(1);
});
