<?php

declare(strict_types=1);

use App\Actions\Authorization\SyncPermissionOverridesAction;
use App\Actions\Authorization\SyncUserRolesAction;
use App\Actions\Teams\SyncTeamMembersAction;
use App\Actions\Users\IssueInvitationAction;
use App\Actions\Users\RevokeInvitationLinkAction;
use App\Actions\Users\UpdateManagedUserAction;
use App\Actions\Users\UpdateUserAction;
use App\Enums\Users\UserStatus;
use App\Models\User;
use App\Support\Authorization\AuthorizationDirectory;
use App\Support\Authorization\ManagedAccessGuard;
use App\Support\Authorization\RoleInputRules;
use App\Support\ExtraColumns\ExtraColumnInput;
use App\Support\Sso\SsoEnforcementGate;
use App\Support\Teams\TeamMembershipDirectory;
use App\Support\Users\InvitationLimiter;
use Illuminate\Auth\Access\AuthorizationException;
use Tests\Support\Doubles\GateSpy;
use Tests\Support\Doubles\StaticQueryConnection;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

afterEach(function (): void {
    StaticQueryConnection::uninstall();
});

it('refuses to rename a managed person unless the acting user may change their profile and writes nothing', function (): void {
    $tenantId = ModelStub::ulid('client-tenant');
    $actor = ModelStub::make(User::class, ['id' => ModelStub::ulid('admin'), 'tenant_id' => $tenantId]);
    $target = ModelStub::make(User::class, ['id' => ModelStub::ulid('person'), 'tenant_id' => $tenantId, 'email' => 'pat@client.test', 'salutation' => null, 'first_name' => 'Pat', 'last_name' => 'Doe']);

    $rules = Mockery::mock(RoleInputRules::class);
    $rules->shouldReceive('roleIds')->andReturn([]);
    $rules->shouldReceive('teamRoles')->andReturn([]);

    $updateUser = Mockery::mock(UpdateUserAction::class);
    $updateUser->shouldNotReceive('execute');

    $extraColumns = Mockery::mock(ExtraColumnInput::class);
    $extraColumns->shouldReceive('values')->andReturn([]);

    $action = new UpdateManagedUserAction(
        $updateUser,
        Mockery::mock(SyncUserRolesAction::class),
        Mockery::mock(SyncTeamMembersAction::class),
        Mockery::mock(SyncPermissionOverridesAction::class),
        $rules,
        Mockery::mock(ManagedAccessGuard::class),
        Mockery::mock(AuthorizationDirectory::class),
        Mockery::mock(TeamMembershipDirectory::class),
        Mockery::mock(SsoEnforcementGate::class),
        Mockery::mock(RevokeInvitationLinkAction::class),
        Mockery::mock(IssueInvitationAction::class),
        Mockery::mock(InvitationLimiter::class),
        $extraColumns,
    );

    $spy = GateSpy::allowing();

    expect(fn () => $action->execute($actor, $target, ['email' => 'pat@client.test', 'first_name' => 'Eve', 'last_name' => 'Doe']))->toThrow(AuthorizationException::class)
        ->and($spy->wasAskedFor('updateProfile', $target))->toBeTrue()
        ->and(fn () => $action->execute($actor, $target, ['email' => 'pat@client.test', 'first_name' => 'Pat', 'last_name' => 'Doe', 'locale' => 'en']))->toThrow(AuthorizationException::class);
});

it('revokes the old invitation link and invites the corrected address when an invited person gets a new email, and leaves the link alone otherwise', function (): void {
    StaticQueryConnection::install(static fn (): array => [], static fn (): int => 1);

    $tenantId = ModelStub::ulid('client-tenant');
    $actor = ModelStub::make(User::class, ['id' => ModelStub::ulid('admin'), 'tenant_id' => $tenantId]);
    $invitee = fn (): User => ModelStub::make(User::class, ['id' => ModelStub::ulid('invitee'), 'tenant_id' => $tenantId, 'status' => UserStatus::Invited->value, 'email' => 'pat@typo.test', 'salutation' => null, 'first_name' => null, 'last_name' => null, 'invitation_token_hash' => hash('sha256', 'old-link')]);

    $rules = Mockery::mock(RoleInputRules::class);
    $rules->shouldReceive('roleIds')->andReturn([]);
    $rules->shouldReceive('teamRoles')->andReturn([]);

    $ssoEnforcement = Mockery::mock(SsoEnforcementGate::class);
    $ssoEnforcement->shouldReceive('releasesEnforcedEmail')->andReturnFalse();

    $updateUser = Mockery::mock(UpdateUserAction::class);
    $updateUser->shouldReceive('execute')->andReturnUsing(static fn (User $user, array $attributes): User => $attributes['email'] === 'held@other.test' ? $user : $user->fill($attributes));

    $invitationLimiter = Mockery::mock(InvitationLimiter::class);
    $invitationLimiter->shouldReceive('reserve')->once()->with($tenantId, ['pat@client.test'], 'email');
    $invitationLimiter->shouldReceive('reserve')->once()->with($tenantId, ['held@other.test'], 'email');

    $revoked = [];
    $revokeInvitationLink = Mockery::mock(RevokeInvitationLinkAction::class);
    $revokeInvitationLink->shouldReceive('execute')->andReturnUsing(static function (User $user) use (&$revoked): void {
        $revoked[] = $user->getKey();
    });

    $invited = [];
    $issueInvitation = Mockery::mock(IssueInvitationAction::class);
    $issueInvitation->shouldReceive('execute')->andReturnUsing(static function (User $user, User $invitedBy) use (&$invited): void {
        $invited[] = [$user->getKey(), $invitedBy->getKey()];
    });

    $extraColumns = Mockery::mock(ExtraColumnInput::class);
    $extraColumns->shouldReceive('values')->andReturn([]);

    $action = new UpdateManagedUserAction(
        $updateUser,
        Mockery::mock(SyncUserRolesAction::class),
        Mockery::mock(SyncTeamMembersAction::class),
        Mockery::mock(SyncPermissionOverridesAction::class),
        $rules,
        Mockery::mock(ManagedAccessGuard::class),
        Mockery::mock(AuthorizationDirectory::class),
        Mockery::mock(TeamMembershipDirectory::class),
        $ssoEnforcement,
        $revokeInvitationLink,
        $issueInvitation,
        $invitationLimiter,
        $extraColumns,
    );

    GateSpy::allowing('updatePassword');

    $action->execute($actor, $invitee(), ['email' => 'PAT@typo.test']);

    expect($revoked)->toBe([])
        ->and($invited)->toBe([]);

    $result = $action->execute($actor, $invitee(), ['email' => 'pat@client.test']);

    expect($revoked)->toBe([ModelStub::ulid('invitee')])
        ->and($invited)->toBe([[ModelStub::ulid('invitee'), ModelStub::ulid('admin')]])
        ->and($result->requestedEmail)->toBeNull()
        ->and($result->isInvitationReaddressed)->toBeTrue();

    $kept = $action->execute($actor, $invitee(), ['email' => 'held@other.test']);

    expect($revoked)->toHaveCount(1)
        ->and($invited)->toHaveCount(1)
        ->and($kept->isInvitationReaddressed)->toBeTrue();
});
