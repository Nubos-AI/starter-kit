<?php

declare(strict_types=1);

use App\DTOs\Reports\ReportLinkedFieldBinding;
use App\Enums\Reports\ReportNotExecutableReason;
use App\Exceptions\Reports\ReportNotExecutableException;
use App\Models\FieldDefinition;
use App\Models\ObjectType;
use App\Models\Report;
use App\Policies\Reports\ReportPolicy;
use App\Support\Authorization\FieldVisibilityResolver;
use App\Support\Authorization\TenantBoundary;
use App\Support\Engine\FilterFieldKeyCollector;
use App\Support\Engine\FilterTreeValidator;
use App\Support\Engine\ObjectTypeRegistry;
use App\Support\Engine\SystemFilterFields;
use App\Support\Modules\ModuleAccess;
use App\Support\Reports\ReportDefinitionValidator;
use App\Support\Reports\ReportFieldSource;
use App\Support\Reports\ReportLinkedFieldResolver;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Tests\Support\AccessContext;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $this->tenant = AccessContext::tenant();
    $this->user = AccessContext::actAs(AccessContext::user($this->tenant));
    AccessContext::grant('open.view', 'open.export', 'locked.view', 'locked.export');

    $this->type = fn (string $slug): ObjectType => ModelStub::make(ObjectType::class, ['id' => ModelStub::ulid($slug), 'tenant_id' => $this->tenant->getKey(), 'slug' => $slug]);

    $this->access = Mockery::mock(ModuleAccess::class);
    $this->access->shouldReceive('allowsObjectType')->andReturnUsing(static fn (ObjectType $type): bool => $type->slug !== 'locked');
});

afterEach(function (): void {
    AccessContext::forgetTenant();
    Mockery::close();
});

it('refuses every report ability on an object type whose module is locked although the user may view it', function (string $slug, bool $isAllowed): void {
    $policy = new ReportPolicy(app(TenantBoundary::class), $this->access);
    $objectType = ($this->type)($slug);
    $report = ModelStub::make(Report::class, [
        'id' => ModelStub::ulid('report'),
        'tenant_id' => $this->tenant->getKey(),
        'object_type_id' => $objectType->getKey(),
        'owner_id' => $this->user->getKey(),
    ], ['objectType' => $objectType]);

    expect([$policy->create($this->user, $objectType), $policy->view($this->user, $report), $policy->export($this->user, $report)])
        ->toBe([$isAllowed, $isAllowed, $isAllowed]);
})->with(['available' => ['open', true], 'locked' => ['locked', false]]);

it('refuses a linked report field whose object type belongs to a locked module', function (): void {
    $objectType = ($this->type)('open');
    $linkedType = ($this->type)('locked');
    $relation = ModelStub::make(FieldDefinition::class, ['id' => ModelStub::ulid('relation'), 'object_type_id' => $objectType->getKey(), 'key' => 'partners', 'field_type' => 'relation_has_many', 'is_encrypted' => false, 'is_filterable' => true]);
    $linked = ModelStub::make(FieldDefinition::class, ['id' => ModelStub::ulid('linked'), 'object_type_id' => $linkedType->getKey(), 'key' => 'email', 'field_type' => 'email', 'is_encrypted' => false]);

    $linkedFields = Mockery::mock(ReportLinkedFieldResolver::class);
    $linkedFields->shouldReceive('isQualified')->andReturnUsing(static fn (string $key): bool => str_contains($key, '.'));
    $linkedFields->shouldReceive('resolve')->andReturn(new ReportLinkedFieldBinding('partners.email', $relation, ModelStub::ulid('relationship'), (string) $linkedType->getKey(), $linked));

    $keys = Mockery::mock(FilterFieldKeyCollector::class);
    $keys->shouldReceive('collect')->andReturn([]);
    $visibility = Mockery::mock(FieldVisibilityResolver::class);
    $visibility->shouldReceive('forbiddenReadFieldKeys')->andReturn([]);
    $system = Mockery::mock(SystemFilterFields::class);
    $system->shouldReceive('all')->andReturn(new EloquentCollection);
    $system->shouldReceive('isAgingField', 'isSystemField')->andReturn(false);
    $objectTypes = Mockery::mock(ObjectTypeRegistry::class);
    $objectTypes->shouldReceive('find')->andReturn($linkedType);
    $fields = Mockery::mock(ReportFieldSource::class);
    $fields->shouldReceive('persistedFields')->andReturn(new EloquentCollection([$relation]));
    $filters = Mockery::mock(FilterTreeValidator::class);
    $filters->shouldReceive('validate');

    $validator = new ReportDefinitionValidator($filters, $keys, $visibility, $system, $linkedFields, $objectTypes, $fields, $this->access);

    try {
        $validator->validate(['aggregation_type' => 'count', 'group_by_field_key' => 'partners.email'], $objectType, $this->user);
        $reason = null;
    } catch (ReportNotExecutableException $exception) {
        $reason = $exception->reason;
    }

    expect($reason)->toBe(ReportNotExecutableReason::FieldNotReadable);
});
