<?php

declare(strict_types=1);

use App\Models\ApprovalEvent;
use App\Models\AuditEntry;
use App\Models\ConfigurationArtifactVersion;
use App\Models\FieldDefinitionVersion;
use App\Models\ObjectTypeDefinitionVersion;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Segment;
use App\Support\ExtraColumns\ExtraColumnRegistry;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Model;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $this->bindColumnsFor = static function (Model $prototype): void {
        $config = Mockery::mock(Repository::class);
        $config->shouldReceive('get')->with('extra-columns.tables', [])->andReturn([$prototype->getTable() => [
            'cost_center' => ['type' => 'text_short', 'label' => 'app.cost_center'],
            'internal_note' => ['type' => 'text_long', 'label' => 'app.internal_note', 'editable_when_locked' => true],
        ]]);
        ExtraColumnRegistry::use(new ExtraColumnRegistry($config));
    };

    $this->updating = static function (Model $model): mixed {
        $class = $model::class;

        return $model->getEventDispatcher()->until("eloquent.updating: {$class}", $model);
    };
});

afterEach(function (): void {
    ExtraColumnRegistry::use(null);
    Mockery::close();
});

it('lets a locked native record change only the extra columns released as editable when locked', function (string $modelClass, array $lockedState): void {
    $prototype = new $modelClass;

    if (!$prototype instanceof Model) {
        throw new LogicException("{$modelClass} is not a model.");
    }

    ($this->bindColumnsFor)($prototype);
    $class = $prototype::class;

    $frozen = ModelStub::make($class, [...$lockedState, 'cost_center' => 'KST-1', 'internal_note' => null]);
    $frozen->fill(['cost_center' => 'KST-2']);

    $annotated = ModelStub::make($class, [...$lockedState, 'cost_center' => 'KST-1', 'internal_note' => null]);
    $annotated->fill(['internal_note' => 'Checked by accounting']);

    $smuggled = ModelStub::make($class, [...$lockedState, 'cost_center' => 'KST-1', 'internal_note' => null]);
    $smuggled->fill(['internal_note' => 'Checked by accounting']);
    $smuggled->setAttribute($smuggled->getKeyName(), ModelStub::ulid('another-record'));

    $untouched = ModelStub::make($class, [...$lockedState, 'cost_center' => 'KST-1']);

    expect(fn () => ($this->updating)($frozen))->toThrow(Exception::class)
        ->and(fn () => ($this->updating)($smuggled))->toThrow(Exception::class)
        ->and(fn () => ($this->updating)($untouched))->toThrow(Exception::class)
        ->and(($this->updating)($annotated))->toBeNull()
        ->and($annotated->getDirty())->toBe(['internal_note' => 'Checked by accounting']);
})->with([
    'audit entry' => [AuditEntry::class, []],
    'approval event' => [ApprovalEvent::class, []],
    'configuration artifact version' => [ConfigurationArtifactVersion::class, []],
    'field definition version' => [FieldDefinitionVersion::class, []],
    'object type definition version' => [ObjectTypeDefinitionVersion::class, []],
    'system role' => [Role::class, ['is_system' => true]],
    'system permission' => [Permission::class, ['is_system' => true]],
    'system segment' => [Segment::class, ['is_system' => true]],
]);
