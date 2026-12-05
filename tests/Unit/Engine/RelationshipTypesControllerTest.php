<?php

declare(strict_types=1);

use App\Actions\Engine\BulkDeleteRelationshipTypesAction;
use App\Actions\Engine\CreateRelationshipTypeAction;
use App\Actions\Engine\DeleteRelationshipTypeAction;
use App\Actions\Engine\UpdateRelationshipTypeAction;
use App\Http\Controllers\Engine\RelationshipTypesController;
use App\Models\RelationshipType;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Tests\Support\AccessContext;
use Tests\Support\Doubles\GateSpy;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

afterEach(function (): void {
    AccessContext::forgetTenant();
    Mockery::close();
});

it('refuses to create a relationship type without the create permission before the action runs', function (): void {
    $actor = AccessContext::user(AccessContext::tenant(), [], 'app-manager');
    $spy = GateSpy::allowing();

    $create = Mockery::mock(CreateRelationshipTypeAction::class);
    $create->shouldNotReceive('execute');

    $controller = new RelationshipTypesController(
        $create,
        Mockery::mock(UpdateRelationshipTypeAction::class),
        Mockery::mock(DeleteRelationshipTypeAction::class),
        Mockery::mock(BulkDeleteRelationshipTypesAction::class),
    );

    $request = Request::create('/engine/relationship-types', 'POST', ['cascade_behavior' => 'cascade']);
    $request->setUserResolver(fn (): User => $actor);

    expect(fn () => $controller->store($request))->toThrow(AuthorizationException::class)
        ->and($spy->wasAskedFor('create'))->toBeTrue()
        ->and($spy->calls[0]['arguments'][0] ?? null)->toBe(RelationshipType::class);
});
