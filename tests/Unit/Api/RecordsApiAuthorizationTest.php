<?php

declare(strict_types=1);

use App\Actions\Engine\CreateRecordAction;
use App\Actions\Engine\DeleteRecordAction;
use App\Actions\Engine\UpdateRecordAction;
use App\Http\Controllers\Api\V1\Records\RecordsController;
use App\Models\ObjectType;
use App\Models\User;
use App\Support\Api\ApiQueryCompiler;
use App\Support\Engine\ObjectTypeRegistry;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Tests\Support\AccessContext;
use Tests\Support\Doubles\GateSpy;
use Tests\Support\Doubles\StaticQueryConnection;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $this->tenant = AccessContext::tenant();
    $this->actor = AccessContext::user($this->tenant);

    $objectType = ModelStub::make(ObjectType::class, [
        'id' => ModelStub::ulid('companies-type'),
        'tenant_id' => $this->tenant->getKey(),
        'slug' => 'companies',
    ]);

    $objectTypes = Mockery::mock(ObjectTypeRegistry::class);
    $objectTypes->shouldReceive('bySlug')->with('companies')->andReturn($objectType);

    $this->queryCompiler = Mockery::mock(ApiQueryCompiler::class);
    $this->deleteRecordAction = Mockery::mock(DeleteRecordAction::class);

    $this->controller = new RecordsController(
        $objectTypes,
        $this->queryCompiler,
        Mockery::mock(CreateRecordAction::class),
        Mockery::mock(UpdateRecordAction::class),
        $this->deleteRecordAction,
    );

    $this->request = Request::create('/api/v1/companies', 'GET');
    $this->request->setUserResolver(fn (): User => $this->actor);

    $this->recordId = ModelStub::ulid('company-record');

    StaticQueryConnection::install(fn (): array => [[
        'id' => $this->recordId,
        'tenant_id' => $this->tenant->getKey(),
        'object_type_id' => $objectType->getKey(),
    ]]);

    $this->deleteRequest = function (array $body): Request {
        $request = Request::create("/api/v1/companies/{$this->recordId}", 'DELETE', [], [], [], ['CONTENT_TYPE' => 'application/json'], (string) json_encode($body));
        $request->setUserResolver(fn (): User => $this->actor);

        return $request;
    };
});

afterEach(function (): void {
    StaticQueryConnection::uninstall();
    AccessContext::forgetTenant();
    Mockery::close();
});

it('refuses to list the records of an object type the token holder may not view before any record query is sent', function (): void {
    $permissions = AccessContext::grant('contacts.view');

    $this->queryCompiler->shouldNotReceive('reject');
    $this->queryCompiler->shouldNotReceive('applyToQuery');

    expect(fn () => $this->controller->index($this->request, 'companies'))->toThrow(AuthorizationException::class)
        ->and($permissions->askedFor)->toContain('companies.view');
});

it('refuses to delete a record through the api without the delete right before the delete action runs', function (): void {
    $gate = GateSpy::allowing();

    $this->deleteRecordAction->shouldNotReceive('execute');

    expect(fn () => $this->controller->destroy(($this->deleteRequest)([]), 'companies', $this->recordId))->toThrow(AuthorizationException::class)
        ->and($gate->abilities())->toContain('delete');
});
