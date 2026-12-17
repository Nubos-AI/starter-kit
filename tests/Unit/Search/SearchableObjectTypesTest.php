<?php

declare(strict_types=1);

use App\Models\FieldDefinition;
use App\Models\ObjectType;
use App\Support\Authorization\FieldVisibilityResolver;
use App\Support\Modules\ModuleAccess;
use App\Support\Search\SearchableObjectTypes;
use Tests\Support\AccessContext;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

afterEach(function (): void {
    AccessContext::forgetTenant();
    Mockery::close();
});

it('leaves out an object type whose module is locked for the tenant although the user may view it', function (): void {
    $tenant = AccessContext::tenant();
    $user = AccessContext::actAs(AccessContext::user($tenant));
    AccessContext::grant('companies.view', 'locked.view');

    $open = ModelStub::ulid('companies');
    $locked = ModelStub::ulid('locked');
    $types = ModelStub::collection(ObjectType::class, [['id' => $open, 'slug' => 'companies'], ['id' => $locked, 'slug' => 'locked']]);
    $fields = ModelStub::collection(FieldDefinition::class, array_map(
        static fn (string $type): array => ['id' => ModelStub::ulid("field-{$type}"), 'object_type_id' => $type, 'key' => 'email', 'is_searchable' => true, 'is_encrypted' => false],
        [$open, $locked],
    ));

    $visibility = Mockery::mock(FieldVisibilityResolver::class);
    $visibility->shouldReceive('readableFieldKeys')->andReturn(['email']);
    app()->instance(FieldVisibilityResolver::class, $visibility);
    $access = Mockery::mock(ModuleAccess::class);
    $access->shouldReceive('allowsObjectType')->andReturnUsing(static fn (ObjectType $type): bool => $type->slug !== 'locked');

    expect(array_keys((new SearchableObjectTypes($access))->for($user, null, $types, $fields)))->toBe([$open]);
});
