<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\Role;
use App\Support\Authorization\AuthorizationDirectory;
use App\Support\Authorization\PermissionSubsetGuard;
use App\Support\Authorization\SystemGrantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Tests\Support\AccessContext;
use Tests\Support\Doubles\FakeAuthorizationDirectory;
use Tests\Support\Doubles\RoleHolder;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $this->tenant = AccessContext::tenant();

    $this->permission = ModelStub::make(Permission::class, [
        'id' => ModelStub::ulid('crm.deals.view'),
        'tenant_id' => $this->tenant->getKey(),
        'name' => 'crm.deals.view',
    ]);

    $this->directory = (new FakeAuthorizationDirectory)->withPermissions([$this->permission]);
    app()->instance(AuthorizationDirectory::class, $this->directory);

    $this->role = ModelStub::make(Role::class, [
        'id' => ModelStub::ulid('sales'),
        'tenant_id' => $this->tenant->getKey(),
        'name' => 'sales',
    ], ['permissions' => ModelStub::collection(Permission::class, [])->merge([$this->permission])]);

    $this->actor = RoleHolder::stub(['tenant_id' => $this->tenant->getKey()]);
    $this->guard = fn (): PermissionSubsetGuard => app(PermissionSubsetGuard::class);
    $this->permissionId = (string) $this->permission->getKey();
});

afterEach(function (): void {
    AccessContext::forgetTenant();
});

it('refuses every grant when no acting user is known and no system context is open, as in a background worker', function (): void {
    $resolver = AccessContext::grant('crm.deals.view');

    expect(fn () => ($this->guard)()->assertMayGrantPermissions($this->role, [$this->permissionId]))->toThrow(AuthorizationException::class)
        ->and(fn () => ($this->guard)()->assertMayOverridePermissions([$this->permissionId]))->toThrow(AuthorizationException::class)
        ->and(fn () => ($this->guard)()->assertMayAssignRole($this->role))->toThrow(AuthorizationException::class)
        ->and($resolver->askedFor)->toBe([]);
});

it('checks the explicitly handed actor of a background step against the rights they hold themselves', function (): void {
    AccessContext::grant('store.install');

    expect(fn () => ($this->guard)()->assertMayGrantPermissions($this->role, [$this->permissionId], $this->actor))->toThrow(AuthorizationException::class)
        ->and(fn () => ($this->guard)()->assertMayOverridePermissions([$this->permissionId], $this->actor))->toThrow(AuthorizationException::class)
        ->and(fn () => ($this->guard)()->assertMayAssignRole($this->role, $this->actor))->toThrow(AuthorizationException::class);

    AccessContext::grant('store.install', 'crm.deals.view');

    expect(fn () => ($this->guard)()->assertMayGrantPermissions($this->role, [$this->permissionId], $this->actor))->not->toThrow(AuthorizationException::class)
        ->and(fn () => ($this->guard)()->assertMayAssignRole($this->role, $this->actor))->not->toThrow(AuthorizationException::class);
});

it('lets only an explicitly opened system context grant without an acting user', function (): void {
    $resolver = AccessContext::grant();
    $system = app(SystemGrantContext::class);

    $system->run(fn () => ($this->guard)()->assertMayGrantPermissions($this->role, [$this->permissionId]));
    $system->run(fn () => ($this->guard)()->assertMayAssignRole($this->role));

    expect($system->isActive())->toBeFalse()
        ->and($resolver->askedFor)->toBe([])
        ->and(fn () => ($this->guard)()->assertMayAssignRole($this->role))->toThrow(AuthorizationException::class);
});
