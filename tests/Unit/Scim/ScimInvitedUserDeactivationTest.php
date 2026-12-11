<?php

declare(strict_types=1);

use App\Actions\Scim\UpdateScimUserAction;
use App\Actions\Users\SetUserStatusAction;
use App\DTOs\Scim\ScimUserChanges;
use App\Enums\Users\UserStatus;
use App\Exceptions\Scim\ScimException;
use App\Models\ScimToken;
use App\Models\User;
use App\Support\Audit\AdminArtifactAuditor;
use App\Support\Scim\ScimAccessGuard;
use Tests\Support\Doubles\StaticQueryConnection;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $accessGuard = Mockery::mock(ScimAccessGuard::class);
    $accessGuard->shouldReceive('assertMaySteer', 'assertMayChangeIdentity');
    app()->instance(ScimAccessGuard::class, $accessGuard);

    $auditor = Mockery::mock(AdminArtifactAuditor::class);
    $auditor->shouldReceive('recordEvent');
    app()->instance(AdminArtifactAuditor::class, $auditor);

    $this->setUserStatus = Mockery::mock(SetUserStatusAction::class);
    $this->setUserStatus->shouldNotReceive('execute');
    app()->instance(SetUserStatusAction::class, $this->setUserStatus);

    $this->tenantId = ModelStub::ulid('acme');
    $this->token = ModelStub::make(ScimToken::class, ['id' => ModelStub::ulid('scim-token'), 'tenant_id' => $this->tenantId]);
    $this->invitee = ModelStub::make(User::class, [
        'id' => ModelStub::ulid('bob'),
        'tenant_id' => $this->tenantId,
        'email' => 'bob@acme.test',
        'status' => UserStatus::Invited->value,
        'invitation_token_hash' => hash('sha256', 'mailed-link'),
        'invitation_expires_at' => '2026-12-20 10:00:00',
    ]);
});

afterEach(function (): void {
    StaticQueryConnection::uninstall();
});

it('withdraws a pending invitation when the identity provider deactivates the invitee, so the mailed link can no longer be accepted', function (): void {
    $connection = StaticQueryConnection::install(static fn (): array => [], static fn (): int => 1);

    $updated = app(UpdateScimUserAction::class)->execute($this->token, $this->invitee, new ScimUserChanges(['is_active' => false]));

    $write = collect($connection->writtenStatements)->first(static fn (array $statement): bool => str_starts_with($statement['sql'], 'update "users"'));

    expect($updated->status)->toBe(UserStatus::Blocked)
        ->and($updated->invitation_token_hash)->toBeNull()
        ->and($write)->not->toBeNull()
        ->and($write['sql'])->toContain('"invitation_token_hash" = ?')
        ->and($write['bindings'])->toContain(UserStatus::Blocked->value);
});

it('refuses to activate a pending invitation through scim with a scim error and changes nothing', function (): void {
    $connection = StaticQueryConnection::install(static fn (): array => [], static fn (): int => 1);

    expect(fn () => app(UpdateScimUserAction::class)->execute($this->token, $this->invitee, new ScimUserChanges(['is_active' => true])))
        ->toThrow(ScimException::class)
        ->and($connection->writtenSqlOf('users'))->toBe([]);
});
