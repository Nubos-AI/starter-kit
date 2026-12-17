<?php

declare(strict_types=1);

use App\Enums\Scim\ScimErrorType;
use App\Exceptions\Scim\ScimException;
use App\Http\Controllers\Scim\ScimGroupsController;
use App\Http\Controllers\Scim\ScimUsersController;
use App\Models\ScimToken;
use App\Support\Scim\ScimGroupDirectory;
use App\Support\Scim\ScimUserDirectory;
use Illuminate\Http\Request;
use Tests\Support\Doubles\GateSpy;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

it('answers a filter sent as a list with the scim invalid filter error before any directory is queried', function (string $controller, string $directory): void {
    GateSpy::allowing('provision');

    $unqueried = Mockery::mock($directory);
    $unqueried->shouldNotReceive('page');
    app()->instance($directory, $unqueried);

    $request = Request::create('/scim/v2/probe', 'GET', ['filter' => ['userName']]);
    $request->attributes->set('scim_token', ModelStub::make(ScimToken::class, ['id' => ModelStub::ulid('scim-token'), 'tenant_id' => ModelStub::ulid('tenant')]));

    $refusal = null;

    try {
        app($controller)->index($request);
    } catch (ScimException $exception) {
        $refusal = $exception;
    }

    expect($refusal)->toBeInstanceOf(ScimException::class)
        ->and($refusal?->status)->toBe(400)
        ->and($refusal?->scimType)->toBe(ScimErrorType::InvalidFilter);
})->with([
    'users' => [ScimUsersController::class, ScimUserDirectory::class],
    'groups' => [ScimGroupsController::class, ScimGroupDirectory::class],
]);
