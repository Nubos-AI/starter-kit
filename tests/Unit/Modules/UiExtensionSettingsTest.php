<?php

declare(strict_types=1);

use App\Actions\Modules\UpdateUiExtensionSettingsAction;
use App\Contracts\Modules\ObjectTypeRolesInterface;
use App\Http\Controllers\Modules\UiExtensionSettingsController;
use App\Models\UiExtensionSetting;
use App\Models\User;
use App\Support\Authorization\TenantRoleOptions;
use App\Support\Modules\ModuleCatalog;
use App\Support\Modules\ModuleRegistry;
use App\Support\Modules\UiExtensionPoints;
use App\Support\Modules\UiExtensionSettings;
use App\Support\Modules\UiModuleRegistry;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Tests\Support\AccessContext;
use Tests\Support\Doubles\GateSpy;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $this->tenant = AccessContext::tenant();
    $this->user = AccessContext::actAs(AccessContext::user($this->tenant));
    $this->salesRole = ModelStub::ulid('sales-role');
    $this->supportRole = ModelStub::ulid('support-role');

    $this->setting = fn (string $extensionId, bool $isEnabled, ?array $roleIds = null): UiExtensionSetting => ModelStub::make(UiExtensionSetting::class, [
        'tenant_id' => $this->tenant->getKey(),
        'extension_id' => $extensionId,
        'is_enabled' => $isEnabled,
        'position' => null,
        'role_ids' => $roleIds,
    ]);

    $this->userWithRoles = function (array $roleIds): User {
        $user = Mockery::mock(User::class)->makePartial();
        $user->setRawAttributes($this->user->getAttributes());
        $user->exists = true;
        $user->shouldReceive('getAttribute')->with('role_ids')->andReturn($roleIds);
        $user->shouldReceive('getAttribute')->withAnyArgs()->passthru();

        return $user;
    };

    $this->registryOf = function (array $settings): UiModuleRegistry {
        $modules = Mockery::mock(ModuleRegistry::class);
        $modules->shouldReceive('all')->andReturn(['nubos/alpha']);

        $catalog = Mockery::mock(ModuleCatalog::class);
        $catalog->shouldReceive('has')->andReturn(true);
        $catalog->shouldReceive('manifest')->with('nubos/alpha')->andReturn(['apiVersion' => 1, 'extensions' => array_map(
            static fn (string $id): array => ['id' => $id, 'point' => 'records.form.sections', 'component' => 'domains/alpha/ui-alpha/ui/Section.vue', 'order' => 10],
            ['nubos/alpha.open', 'nubos/alpha.disabled', 'nubos/alpha.sales-only'],
        )]);

        $config = Mockery::mock(Repository::class);
        $config->shouldReceive('get')->andReturnUsing(static fn (string $key, mixed $default = null): mixed => $default);

        $tenantSettings = Mockery::mock(UiExtensionSettings::class);
        $tenantSettings->shouldReceive('current')->andReturn($settings);

        $roles = Mockery::mock(ObjectTypeRolesInterface::class);
        $roles->shouldReceive('rolesOf')->andReturn([]);

        return new UiModuleRegistry([], $modules, $catalog, $config, $tenantSettings, $roles);
    };

    $this->action = Mockery::mock(UpdateUiExtensionSettingsAction::class);
    $this->controller = new UiExtensionSettingsController(
        Mockery::mock(UiModuleRegistry::class),
        Mockery::mock(UiExtensionSettings::class),
        Mockery::mock(UiExtensionPoints::class),
        Mockery::mock(TenantRoleOptions::class),
        $this->action,
    );
    $this->input = ['settings' => [['extension_id' => 'nubos/alpha.open', 'is_enabled' => false, 'position' => 3, 'role_ids' => []]], 'tenant_id' => 'foreign-tenant'];

    $this->request = fn (array $input = [], ?User $user = null): Request => tap(Request::create('/probe', 'PUT', $input), fn (Request $request) => $request->setUserResolver(fn (): User => $user ?? $this->user));
});

afterEach(function (): void {
    AccessContext::forgetTenant();
    Mockery::close();
});

it('leaves a tenant-disabled contribution and one restricted to roles the acting user lacks out of the shared payload', function (): void {
    $settings = [
        'nubos/alpha.disabled' => ($this->setting)('nubos/alpha.disabled', false),
        'nubos/alpha.sales-only' => ($this->setting)('nubos/alpha.sales-only', true, [$this->salesRole]),
    ];

    $denied = ($this->registryOf)($settings)->share(($this->request)([], ($this->userWithRoles)([$this->supportRole])))['uiExtensions'];
    $allowed = ($this->registryOf)($settings)->share(($this->request)([], ($this->userWithRoles)([$this->supportRole, $this->salesRole])))['uiExtensions'];

    expect(array_column($denied, 'id'))->toBe(['nubos/alpha.open'])
        ->and(array_column($allowed, 'id'))->toBe(['nubos/alpha.open', 'nubos/alpha.sales-only']);
});

it('refuses to change the contribution settings without the permission before the action runs', function (): void {
    $spy = GateSpy::allowing();
    $this->action->shouldNotReceive('execute');

    expect(fn () => $this->controller->update(($this->request)($this->input)))->toThrow(AuthorizationException::class)
        ->and($spy->abilities())->toBe(['update']);
});

it('hands only the settings of the request to the action together with the acting user', function (): void {
    GateSpy::allowing('update');
    $received = null;
    $this->action->shouldReceive('execute')->once()->andReturnUsing(function (User $actor, array $data) use (&$received): never {
        $received = ['actor' => $actor, 'data' => $data];

        throw new RuntimeException('saved');
    });

    expect(fn () => $this->controller->update(($this->request)($this->input)))->toThrow(RuntimeException::class, 'saved')
        ->and($received['actor'])->toBe($this->user)
        ->and($received['data'])->toBe(['settings' => $this->input['settings']]);
});
