<?php

declare(strict_types=1);

use App\Actions\Sso\RevokeLocalSessionsAction;
use App\Actions\Sso\UpdateSsoConnectionAction;
use App\Actions\Sso\VerifySsoDomainAction;
use App\DTOs\Sso\OidcProviderMetadata;
use App\Enums\Tenancy\DomainProofPurpose;
use App\Models\User;
use App\Support\Audit\AdminArtifactAuditor;
use App\Support\Authorization\PermissionSubsetGuard;
use App\Support\ExtraColumns\ExtraColumnInput;
use App\Support\Sso\OidcProviderClient;
use App\Support\Tenancy\DnsLookup;
use App\Support\Tenancy\DomainProof;
use App\Support\Users\ServiceAccountEmail;
use Illuminate\Validation\ValidationException;
use Tests\Support\Doubles\StaticQueryConnection;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $this->tenantId = ModelStub::ulid('tenant');
    $this->row = [
        'id' => ModelStub::ulid('connection'),
        'tenant_id' => $this->tenantId,
        'is_enabled' => true,
        'is_enforced' => false,
        'is_jit_enabled' => false,
        'issuer_url' => 'https://idp.example.test',
        'client_id' => 'client-1',
        'client_secret' => 'stored-ciphertext',
        'allowed_domains' => '["company.test"]',
        'domain_proof_nonce' => 'proven-nonce',
    ];
    $this->auditor = Mockery::mock(AdminArtifactAuditor::class);
    $this->auditor->shouldReceive('recordEvent');

    $this->updateWith = function (array $data): array {
        $database = StaticQueryConnection::install(
            fn (string $sql): array => str_contains($sql, 'from "sso_connections"') ? [$this->row] : [],
            static fn (): int => 1,
        );
        $provider = Mockery::mock(OidcProviderClient::class);
        $provider->shouldReceive('metadata')->andReturnUsing(static fn (string $issuer): OidcProviderMetadata => new OidcProviderMetadata(rtrim($issuer, '/'), "{$issuer}/authorize", "{$issuer}/token", "{$issuer}/jwks", []));
        $serviceAccounts = Mockery::mock(ServiceAccountEmail::class);
        $serviceAccounts->shouldReceive('isReservedDomain')->andReturnFalse();
        $extraColumns = Mockery::mock(ExtraColumnInput::class);
        $extraColumns->shouldReceive('rules', 'attributes', 'values')->andReturn([]);

        $action = new UpdateSsoConnectionAction(
            $this->auditor,
            $provider,
            Mockery::mock(PermissionSubsetGuard::class),
            $serviceAccounts,
            Mockery::mock(RevokeLocalSessionsAction::class),
            $extraColumns,
        );
        $actingUser = ModelStub::make(User::class, ['id' => ModelStub::ulid('admin'), 'tenant_id' => $this->tenantId]);
        $errors = [];

        try {
            $action->execute($actingUser, [
                'is_enabled' => true,
                'is_enforced' => false,
                'is_jit_enabled' => false,
                'issuer_url' => 'https://idp.example.test',
                'client_id' => 'client-1',
                'client_secret' => '',
                'allowed_domains' => ['company.test'],
                ...$data,
            ]);
        } catch (ValidationException $exception) {
            $errors = array_keys($exception->errors());
        }

        return ['errors' => $errors, 'writes' => $database->writtenStatements];
    };

    $this->verifyAgainst = function (array $lockedRow): array {
        $database = StaticQueryConnection::install(
            fn (string $sql): array => match (true) {
                !str_contains($sql, 'from "sso_connections"') => [],
                str_contains($sql, 'for update') => [[...$this->row, ...$lockedRow]],
                default => [$this->row],
            },
            static fn (): int => 1,
        );
        $record = DomainProof::recordFor(DomainProofPurpose::Sso, $this->tenantId, 'company.test', 'proven-nonce');
        $dns = Mockery::mock(DnsLookup::class);
        $dns->shouldReceive('txtOf')->with($record['name'])->andReturn([$record['value']]);
        $errors = [];

        try {
            (new VerifySsoDomainAction($this->auditor, $dns, Mockery::mock(RevokeLocalSessionsAction::class)))
                ->execute($this->tenantId, ['domain' => 'company.test']);
        } catch (ValidationException $exception) {
            $errors = array_keys($exception->errors());
        }

        return ['errors' => $errors, 'claims' => $database->writtenSqlOf('sso_verified_domains')];
    };
});

afterEach(function (): void {
    StaticQueryConnection::uninstall();
    Mockery::close();
});

it('never carries the stored client secret over to another issuer or client', function (): void {
    foreach ([['issuer_url' => 'https://idp.attacker.test'], ['client_id' => 'client-2']] as $change) {
        $enabled = ($this->updateWith)($change);

        expect($enabled['errors'])->toBe(['client_secret'])
            ->and($enabled['writes'])->toBe([]);

        $disabled = ($this->updateWith)([...$change, 'is_enabled' => false]);

        expect($disabled['errors'])->toBe([])
            ->and($disabled['writes'][0]['sql'])->toStartWith('update "sso_connections"')->toContain('"client_secret" = ?')
            ->and($disabled['writes'][0]['bindings'])->toContain(null)
            ->and($disabled['writes'][0]['bindings'])->not->toContain('stored-ciphertext');
    }

    $unchanged = ($this->updateWith)(['issuer_url' => 'https://idp.example.test/', 'is_jit_enabled' => false]);

    expect($unchanged['errors'])->toBe([])
        ->and(implode(' ', array_column($unchanged['writes'], 'sql')))->not->toContain('"client_secret"');
});

it('records a domain proof only while the connection still carries the challenge that was looked up', function (): void {
    foreach ([['domain_proof_nonce' => 'rotated-nonce'], ['allowed_domains' => '["other.test"]']] as $concurrentChange) {
        $outdated = ($this->verifyAgainst)($concurrentChange);

        expect($outdated['errors'])->toBe(['allowed_domains'])
            ->and($outdated['claims'])->toBe([]);
    }

    $current = ($this->verifyAgainst)([]);

    expect($current['errors'])->toBe([])
        ->and($current['claims'])->toHaveCount(1);
});
