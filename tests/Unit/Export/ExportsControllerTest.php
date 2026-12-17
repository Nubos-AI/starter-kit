<?php

declare(strict_types=1);

use App\Actions\Export\StartRecordExportAction;
use App\Contracts\Export\ExportDispatcherInterface;
use App\Http\Controllers\Export\ExportsController;
use App\Models\ExportJob;
use App\Models\ObjectType;
use App\Models\User;
use App\Support\Export\ExportRetention;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AccessContext;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

afterEach(function (): void {
    AccessContext::forgetTenant();
    Mockery::close();
});

it('refuses the export status to a user without the export permission before any export run is looked up', function (): void {
    $tenant = AccessContext::tenant();
    $actor = AccessContext::user($tenant, [], 'export-outsider');
    $permissions = AccessContext::grant('companies.view');

    $objectType = ModelStub::make(ObjectType::class, ['id' => ModelStub::ulid('companies'), 'tenant_id' => $tenant->getKey(), 'slug' => 'companies']);

    $controller = new ExportsController(Mockery::mock(StartRecordExportAction::class), Mockery::mock(ExportDispatcherInterface::class), new ExportRetention(Mockery::mock(Repository::class)));

    $request = Request::create('/engine/export/companies/status/x', 'GET');
    $request->setUserResolver(fn (): User => $actor);

    expect(fn () => $controller->status($request, $objectType, ModelStub::ulid('export-run')))->toThrow(AuthorizationException::class)
        ->and($permissions->askedFor)->toContain('companies.export');
});

it('refuses the download of an export older than the retention window without touching its file', function (): void {
    $tenant = AccessContext::tenant();
    $actor = AccessContext::user($tenant, [], 'export-owner');
    AccessContext::grant('companies.export', 'companies.view');

    $config = Mockery::mock(Repository::class);
    $config->shouldReceive('get')->with('engine.bulk.export_retention_days')->andReturn(7);

    $objectType = ModelStub::make(ObjectType::class, ['id' => ModelStub::ulid('companies'), 'tenant_id' => $tenant->getKey(), 'slug' => 'companies']);
    $exportJob = ModelStub::make(ExportJob::class, [
        'id' => ModelStub::ulid('expired-export'),
        'tenant_id' => $tenant->getKey(),
        'object_type_id' => $objectType->getKey(),
        'user_id' => $actor->getKey(),
        'scope' => json_encode(['kind' => 'records']),
        'result_path' => "exports/{$tenant->getKey()}/expired.csv",
        'created_at' => CarbonImmutable::now()->subDays(8)->toDateTimeString(),
    ]);

    Storage::shouldReceive('disk')->never();
    Storage::shouldReceive('download')->never();

    $controller = new ExportsController(Mockery::mock(StartRecordExportAction::class), Mockery::mock(ExportDispatcherInterface::class), new ExportRetention($config));

    $request = Request::create('/engine/export/companies/download/x', 'GET');
    $request->setUserResolver(fn (): User => $actor);

    expect(fn () => $controller->download($request, $objectType, $exportJob))->toThrow(AuthorizationException::class);
});
