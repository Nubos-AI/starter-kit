<?php

declare(strict_types=1);

use App\Contracts\Tenancy\PlatformHostClaimInterface;
use App\Support\Tenancy\PublicSiteProviders;
use App\Support\Tenancy\WelcomeTenantResolver;
use Tests\Support\Doubles\StaticQueryConnection;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $this->claim = new class implements PlatformHostClaimInterface
    {
        /** @var list<string> */
        public array $asked = [];

        public function claims(string $host): bool
        {
            $this->asked[] = $host;

            return $host === 'acme.portal.platform-claims.test';
        }
    };
    $this->connection = StaticQueryConnection::install(static fn (): array => []);
    $this->resolver = new WelcomeTenantResolver(new PublicSiteProviders, [$this->claim]);
});

afterEach(function (): void {
    StaticQueryConnection::uninstall();
    Mockery::close();
});

it('certifies a host a module claims and refuses an unclaimed host nobody owns', function (): void {
    expect($this->resolver->isCertifiable('ACME.portal.platform-claims.test.'))->toBeTrue()
        ->and($this->resolver->isCertifiable('ghost.portal.platform-claims.test'))->toBeFalse()
        ->and($this->resolver->isCertifiable('not a host'))->toBeFalse()
        ->and($this->claim->asked)->toBe(['acme.portal.platform-claims.test', 'ghost.portal.platform-claims.test']);
});
