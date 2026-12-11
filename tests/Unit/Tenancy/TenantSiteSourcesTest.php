<?php

declare(strict_types=1);

use App\Actions\Tenancy\ReleaseLapsedDomainClaimsAction;
use App\Actions\Tenancy\VerifyDomainClaimAction;
use App\Actions\Tenancy\VerifyTenantDomainAction;
use App\Contracts\Tenancy\TenantSiteSourceInterface;
use App\Support\Modules\ModuleCatalog;
use App\Support\Modules\ModuleRegistry;
use App\Support\Modules\RegisteredModuleComponents;
use App\Support\Tenancy\DnsLookup;
use App\Support\Tenancy\OwnDomains;
use App\Support\Tenancy\PublicSiteProviders;
use App\Support\Tenancy\TenantDomainClaims;
use App\Support\Tenancy\TenantSiteSources;
use App\Support\Tenancy\WelcomeTenantResolver;
use Illuminate\Validation\ValidationException;
use Tests\Support\AccessContext;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $this->tenant = AccessContext::tenant();
    $this->tenant->setRawAttributes([...$this->tenant->getAttributes(), 'slug' => 'acme', 'domain' => 'kunden.acme.test', 'domain_verified_at' => null], true);

    $this->activeSource = Mockery::mock(TenantSiteSourceInterface::class);
    $this->withdrawnSource = Mockery::mock(TenantSiteSourceInterface::class);

    $catalog = Mockery::mock(ModuleCatalog::class);
    $catalog->shouldReceive('owner')->andReturnUsing(fn (object $component): string => $component === $this->activeSource ? 'nubos/portal' : 'nubos/withdrawn');
    $registry = Mockery::mock(ModuleRegistry::class);
    $registry->shouldReceive('has')->andReturnUsing(static fn (string $module): bool => $module === 'nubos/portal');

    $sources = new TenantSiteSources((new RegisteredModuleComponents($catalog, $registry))->lazy(
        TenantSiteSourceInterface::class,
        [$this->activeSource, $this->withdrawnSource],
    ));

    $this->welcome = Mockery::mock(WelcomeTenantResolver::class);
    $this->welcome->shouldReceive('subdomainOf')->andReturn('acme.nubos.test');
    $this->welcome->shouldReceive('addressOf')->andReturn('https://acme.nubos.test');

    $this->dns = Mockery::mock(DnsLookup::class);
    $this->ownDomains = new OwnDomains($this->dns, $this->welcome, $sources);
    $this->stillVerifying = Mockery::mock(ReleaseLapsedDomainClaimsAction::class);
    $this->stillVerifying->shouldReceive('execute')->andReturnFalse();
});

afterEach(function (): void {
    AccessContext::forgetTenant();
    Mockery::close();
});

it('refuses to verify an own domain that a site of another source already holds', function (): void {
    $this->dns->shouldReceive('cnameOf')->with('kunden.acme.test')->andReturn('acme.nubos.test');
    $this->activeSource->shouldReceive('claimsDomain')->once()->with('kunden.acme.test', (string) $this->tenant->getKey(), OwnDomains::$tenantSiteKey)->andReturn(true);
    $this->withdrawnSource->shouldNotReceive('claimsDomain');

    $claims = new TenantDomainClaims($this->welcome);
    $action = new VerifyTenantDomainAction(
        $this->welcome,
        $claims,
        new VerifyDomainClaimAction($this->ownDomains, new PublicSiteProviders([]), $claims, $this->stillVerifying),
    );

    expect(fn () => $action->execute($this->tenant))->toThrow(ValidationException::class)
        ->and($this->tenant->domain_verified_at)->toBeNull();
});
