<?php

declare(strict_types=1);

use App\Actions\Users\IssueInvitationAction;
use App\Actions\Users\ResendInvitationAction;
use App\Enums\Users\UserStatus;
use App\Models\User;
use App\Support\Users\InvitationLimiter;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Validation\ValidationException;
use Tests\Support\ModelStub;
use Tests\Support\RouteShape;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $config = Mockery::mock(Repository::class);
    $config->shouldReceive('get')->with('users.invitation.max_per_address_per_day')->andReturn(2);
    $config->shouldReceive('get')->with('users.invitation.max_per_tenant_per_hour')->andReturn(4);

    $this->limiter = new InvitationLimiter(new RateLimiter(new CacheRepository(new ArrayStore)), $config);
});

afterEach(function (): void {
    Mockery::close();
});

it('stops mailing one invited address after its daily share and issues nothing beyond it', function (): void {
    $actor = ModelStub::make(User::class, ['id' => ModelStub::ulid('owner'), 'tenant_id' => ModelStub::ulid('tenant')]);
    $invitee = ModelStub::make(User::class, ['id' => ModelStub::ulid('invitee'), 'tenant_id' => ModelStub::ulid('tenant'), 'email' => 'Victim@example.test', 'status' => UserStatus::Invited->value]);

    $issueInvitation = Mockery::mock(IssueInvitationAction::class);
    $issueInvitation->shouldReceive('execute')->twice();

    $resend = new ResendInvitationAction($issueInvitation, $this->limiter);
    $resend->execute($invitee, $actor);
    $resend->execute($invitee, $actor);

    expect(fn () => $resend->execute($invitee, $actor))->toThrow(ValidationException::class)
        ->and(fn () => $this->limiter->reserve(ModelStub::ulid('other-tenant'), ['victim@example.test'], 'emails'))->toThrow(ValidationException::class);
});

it('caps the addresses one tenant may submit per hour and charges nothing for a refused submission', function (): void {
    $tenantId = ModelStub::ulid('tenant');

    $this->limiter->reserve($tenantId, ['a@example.test', 'b@example.test', 'c@example.test'], 'emails');

    expect(fn () => $this->limiter->reserve($tenantId, ['d@example.test', 'e@example.test'], 'emails'))->toThrow(ValidationException::class);

    $this->limiter->reserve($tenantId, ['d@example.test'], 'emails');

    expect(fn () => $this->limiter->reserve($tenantId, ['e@example.test'], 'emails'))->toThrow(ValidationException::class);

    expect(RouteShape::named('engine.users.invite.store')->declaredMiddleware())->toContain('throttle:10,1,user-invitations-store')
        ->and(RouteShape::named('engine.users.invite.resend')->declaredMiddleware())->toContain('throttle:10,1,user-invitations-resend');
});
