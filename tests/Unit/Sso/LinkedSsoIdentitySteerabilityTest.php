<?php

declare(strict_types=1);

use App\Actions\Sso\LinkUserIdentityAction;
use App\Actions\Sso\ProvisionIdentityUserAction;
use App\Actions\Sso\ResolveSsoUserAction;
use App\Actions\Users\ConsumeInvitationAction;
use App\Actions\Users\ReleaseUnverifiedRegistrationAction;
use App\DTOs\Sso\IdTokenClaims;
use App\Enums\Sso\SsoFailure;
use App\Enums\Users\UserStatus;
use App\Exceptions\Sso\SsoLoginException;
use App\Models\SsoConnection;
use App\Models\User;
use App\Support\Authorization\AuthorizationDirectory;
use App\Support\Authorization\PermissionSubsetGuard;
use App\Support\Sso\SsoUserDirectory;
use Tests\Support\AccessContext;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $tenantId = ModelStub::ulid('tenant');
    $this->linked = ModelStub::make(User::class, ['id' => ModelStub::ulid('linked'), 'tenant_id' => $tenantId, 'status' => UserStatus::Accepted->value]);
    $this->linked->setRelation('tenant', null);
    $configurer = ModelStub::make(User::class, ['id' => ModelStub::ulid('configurer'), 'tenant_id' => $tenantId, 'status' => UserStatus::Accepted->value]);
    $this->connection = ModelStub::make(SsoConnection::class, ['id' => ModelStub::ulid('connection'), 'tenant_id' => $tenantId, 'configured_by_id' => $configurer->getKey()], ['configurer' => $configurer]);
    $this->claims = new IdTokenClaims('https://idp.example.test', 'subject-1', null, false, null, null);
    $this->subsetGuard = Mockery::mock(PermissionSubsetGuard::class);

    $users = Mockery::mock(SsoUserDirectory::class);
    $users->shouldReceive('byIdentity')->andReturn($this->linked);

    $this->action = new ResolveSsoUserAction(
        $users,
        Mockery::mock(ProvisionIdentityUserAction::class),
        Mockery::mock(LinkUserIdentityAction::class),
        Mockery::mock(ConsumeInvitationAction::class),
        Mockery::mock(ReleaseUnverifiedRegistrationAction::class),
        $this->subsetGuard,
        Mockery::mock(AuthorizationDirectory::class),
    );

    AccessContext::grant('sso.manage');
});

afterEach(function (): void {
    Mockery::close();
});

it('signs an owner or super admin in through a linked identity like every other member', function (): void {
    $owner = Mockery::mock(User::class.'[isEscalatedAuthority]', [[]]);
    $owner->setRawAttributes(['id' => ModelStub::ulid('owner'), 'tenant_id' => $this->connection->tenant_id, 'status' => UserStatus::Accepted->value]);
    $owner->exists = true;
    $owner->setRelation('tenant', null);
    $owner->shouldReceive('isEscalatedAuthority')->andReturnTrue();

    $users = Mockery::mock(SsoUserDirectory::class);
    $users->shouldReceive('byIdentity')->andReturn($owner);
    $this->subsetGuard->shouldReceive('maySteerAccount')->andReturnTrue();

    $action = new ResolveSsoUserAction(
        $users,
        Mockery::mock(ProvisionIdentityUserAction::class),
        Mockery::mock(LinkUserIdentityAction::class),
        Mockery::mock(ConsumeInvitationAction::class),
        Mockery::mock(ReleaseUnverifiedRegistrationAction::class),
        $this->subsetGuard,
        Mockery::mock(AuthorizationDirectory::class),
    );

    expect($action->execute($this->connection, $this->claims))->toBe($owner);
});

it('refuses a linked identity whose account has outgrown the rights of the connection configurer and admits it while it stays steerable', function (): void {
    $this->subsetGuard->shouldReceive('maySteerAccount')->once()->andReturnFalse();

    $failure = null;

    try {
        $this->action->execute($this->connection, $this->claims);
    } catch (SsoLoginException $exception) {
        $failure = $exception->failure;
    }

    expect($failure)->toBe(SsoFailure::UnsteerableAccount);

    $this->subsetGuard->shouldReceive('maySteerAccount')->once()->andReturnTrue();

    expect($this->action->execute($this->connection, $this->claims))->toBe($this->linked);
});
