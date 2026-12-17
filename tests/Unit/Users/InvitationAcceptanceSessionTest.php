<?php

declare(strict_types=1);

use App\Actions\Users\AcceptInvitationAction;
use App\Http\Controllers\Users\InvitationAcceptanceController;
use App\Models\User;
use App\Support\Users\PendingInvitationResolver;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Tests\Support\Doubles\GateSpy;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $this->invited = ModelStub::make(User::class, ['id' => ModelStub::ulid('invited-user'), 'tenant_id' => ModelStub::ulid('tenant-b'), 'email' => 'invited@example.test']);
    $this->signedIn = ModelStub::make(User::class, ['id' => ModelStub::ulid('signed-in-user'), 'tenant_id' => ModelStub::ulid('tenant-a'), 'email' => 'signed-in@example.test']);

    $invitations = Mockery::mock(PendingInvitationResolver::class);
    $invitations->shouldReceive('resolveOrFail')->with('invitation-token')->andReturn($this->invited);
    $acceptance = Mockery::mock(AcceptInvitationAction::class);
    $acceptance->shouldReceive('execute')->once();

    $this->controller = new InvitationAcceptanceController($invitations, $acceptance);
    GateSpy::allowing('acceptInvitation');
});

afterEach(function (): void {
    Mockery::close();
});

it('signs the previous account out and drops its session state before the invited account takes over the browser', function (): void {
    $session = app('session.store');
    $session->put('sso.authenticated_tenant_id', ModelStub::ulid('tenant-a'));
    $request = Request::create('/invitations/invitation-token', 'POST');
    $request->setLaravelSession($session);
    $request->setUserResolver(fn (): User => $this->signedIn);

    $guard = Mockery::mock(StatefulGuard::class);
    $guard->shouldReceive('logout')->once();
    Auth::shouldReceive('userResolver')->andReturn(fn (): User => $this->signedIn);
    Auth::shouldReceive('guard')->andReturn($guard);
    Auth::shouldReceive('login')->once()->with($this->invited);

    $this->controller->store($request, 'invitation-token');

    expect($session->has('sso.authenticated_tenant_id'))->toBeFalse();
});
