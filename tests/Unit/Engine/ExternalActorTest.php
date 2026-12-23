<?php

declare(strict_types=1);

use App\Actions\Engine\UpdateRecordAction;
use App\Enums\Timeline\TimelineChannel;
use App\Models\CustomRecord;
use App\Models\FieldDefinition;
use App\Models\ObjectType;
use App\Support\Audit\ActingActor;
use App\Support\Audit\ActorDescriptor;
use App\Support\Audit\ActorResolver;
use App\Support\Authorization\FieldVisibilityResolver;
use App\Support\Engine\ObjectTypeRegistry;
use Illuminate\Auth\Access\AuthorizationException;
use Tests\Support\AccessContext;
use Tests\Support\ModelStub;
use Tests\Support\QueryShape;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $this->tenant = AccessContext::tenant();
    $this->sessionUser = AccessContext::actAs(AccessContext::user($this->tenant, [], 'backoffice-admin'));
    $this->portalUserId = ModelStub::ulid('portal-user');
});

afterEach(function (): void {
    AccessContext::forgetTenant();
});

it('records a non-user actor for audit while it acts, ahead of the session user, and the session user again afterwards, even when the acting code fails', function (): void {
    $resolver = app(ActorResolver::class);

    $during = app(ActingActor::class)->runAs(
        new ActorDescriptor('portal_user', $this->portalUserId),
        static fn (): array => [$resolver->resolve(), $resolver->channel('portal_user'), $resolver->apiTokenId('portal_user')],
    );

    expect($during)->toBe([[$this->portalUserId, 'portal_user'], TimelineChannel::System, null])
        ->and($resolver->resolve())->toBe([(string) $this->sessionUser->getKey(), 'user'])
        ->and(app(ActingActor::class)->current())->toBeNull()
        ->and(fn () => app(ActingActor::class)->runAs(new ActorDescriptor('portal_user', $this->portalUserId), static fn (): never => throw new RuntimeException('failed')))
        ->toThrow(RuntimeException::class)
        ->and(app(ActingActor::class)->current())->toBeNull()
        ->and($resolver->resolve())->toBe([(string) $this->sessionUser->getKey(), 'user']);
});

it('refuses an actor descriptor that would pose as a core actor or carries no identity', function (string $type, string $id): void {
    expect(static fn (): ActorDescriptor => new ActorDescriptor($type, $id))->toThrow(InvalidArgumentException::class);
})->with([
    'a user' => ['user', 'x'],
    'an automation' => ['automation', 'x'],
    'the system' => ['system', 'x'],
    'a malformed type' => ['Portal User', 'x'],
    'no identity' => ['portal_user', ''],
]);

it('never lets a non-user actor reassign the owner or team of a record, before anything is queried', function (string $attribute): void {
    $record = ModelStub::make(CustomRecord::class, [
        'tenant_id' => $this->tenant->getKey(),
        'object_type_id' => ModelStub::ulid('people'),
        'version' => 1,
        'data' => [],
    ]);
    $thrown = null;

    $attempt = QueryShape::attemptedBy(function () use ($record, $attribute, &$thrown): void {
        try {
            app(ActingActor::class)->runAs(
                new ActorDescriptor('portal_user', $this->portalUserId),
                static fn (): CustomRecord => app(UpdateRecordAction::class)->execute($record, ['version' => 1, $attribute => ModelStub::ulid('someone'), 'data' => ['name' => 'Neu']]),
            );
        } catch (AuthorizationException $exception) {
            $thrown = $exception;
        }
    });

    expect($thrown)->toBeInstanceOf(AuthorizationException::class)
        ->and($attempt)->toBeNull();
})->with(['owner_id', 'team_id']);

it('holds a non-user actor to the field write restrictions of a role-less subject and leaves unrestricted fields writable, before anything is written', function (): void {
    $objectTypeId = ModelStub::ulid('people');
    $record = ModelStub::make(CustomRecord::class, [
        'tenant_id' => $this->tenant->getKey(),
        'object_type_id' => $objectTypeId,
        'version' => 1,
        'data' => [],
    ]);
    $objectTypes = Mockery::mock(ObjectTypeRegistry::class);
    $objectTypes->allows('forRecord')->andReturn(ModelStub::make(ObjectType::class, ['id' => $objectTypeId, 'tenant_id' => $this->tenant->getKey()]));
    $objectTypes->allows('fields')->with($objectTypeId)->andReturn(collect([
        ModelStub::make(FieldDefinition::class, ['id' => ModelStub::ulid('name'), 'object_type_id' => $objectTypeId, 'key' => 'name', 'field_type' => 'text_short']),
        ModelStub::make(FieldDefinition::class, ['id' => ModelStub::ulid('salary'), 'object_type_id' => $objectTypeId, 'key' => 'salary', 'field_type' => 'number']),
    ]));
    app()->instance(ObjectTypeRegistry::class, $objectTypes);
    $fieldRights = Mockery::mock(FieldVisibilityResolver::class);
    $fieldRights->expects('forbiddenWriteFieldKeysWithoutRoles')->with($objectTypeId)->andReturn(['salary']);
    $fieldRights->shouldNotReceive('forbiddenWriteFieldKeys');
    app()->instance(FieldVisibilityResolver::class, $fieldRights);
    $thrown = null;

    $attempt = QueryShape::attemptedBy(function () use ($record, &$thrown): void {
        try {
            app(ActingActor::class)->runAs(
                new ActorDescriptor('portal_user', $this->portalUserId),
                static fn (): CustomRecord => app(UpdateRecordAction::class)->execute($record, ['version' => 1, 'data' => ['name' => 'Neu', 'salary' => 99]]),
            );
        } catch (AuthorizationException $exception) {
            $thrown = $exception;
        }
    });

    expect($thrown)->toBeInstanceOf(AuthorizationException::class)
        ->and($thrown?->getMessage())->toContain('salary')
        ->and($thrown?->getMessage())->not->toContain('name')
        ->and($attempt)->toBeNull();
});
