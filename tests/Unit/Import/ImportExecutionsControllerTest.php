<?php

declare(strict_types=1);

use App\Actions\Import\PrepareRecordImportAction;
use App\Contracts\Import\ImportDispatcherInterface;
use App\Http\Controllers\Import\ImportExecutionsController;
use App\Models\ObjectType;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Tests\Support\AccessContext;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

afterEach(function (): void {
    AccessContext::forgetTenant();
    Mockery::close();
});

it('refuses the import status to a user without the import permission before any import run is looked up', function (): void {
    $tenant = AccessContext::tenant();
    $actor = AccessContext::user($tenant, [], 'import-outsider');
    $permissions = AccessContext::grant('companies.view');

    $objectType = ModelStub::make(ObjectType::class, ['id' => ModelStub::ulid('companies'), 'tenant_id' => $tenant->getKey(), 'slug' => 'companies']);

    $controller = new ImportExecutionsController(Mockery::mock(PrepareRecordImportAction::class), Mockery::mock(ImportDispatcherInterface::class));

    $request = Request::create('/engine/import/companies/status/x', 'GET');
    $request->setUserResolver(fn (): User => $actor);

    expect(fn () => $controller->status($request, $objectType, ModelStub::ulid('import-run')))->toThrow(AuthorizationException::class)
        ->and($permissions->askedFor)->toContain('companies.import');
});
