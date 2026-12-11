<?php

declare(strict_types=1);

use App\Enums\ExtraColumns\ExtraColumnSurface;
use App\Exceptions\ExtraColumns\InvalidExtraColumnException;
use App\Support\CustomFields\FieldTypeRegistry;
use App\Support\ExtraColumns\ExtraColumnInput;
use App\Support\ExtraColumns\ExtraColumnRegistry;
use App\Support\ExtraColumns\RowExtraColumnInput;
use App\Traits\ExtraColumns\HasExtraColumns;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $this->registryOf = static function (array $tables): ExtraColumnRegistry {
        $config = Mockery::mock(Repository::class);
        $config->shouldReceive('get')->with('extra-columns.tables', [])->andReturn($tables);

        return new ExtraColumnRegistry($config);
    };

    $this->bind = function (array $tables): ExtraColumnRegistry {
        $registry = ($this->registryOf)($tables);
        ExtraColumnRegistry::use($registry);

        return $registry;
    };

    $this->widget = static fn (array $attributes = []): Model => new #[Table('widgets')] #[Fillable(['tenant_id', 'name', 'status'])] class($attributes) extends Model
    {
        use HasExtraColumns;
    };
});

afterEach(function (): void {
    ExtraColumnRegistry::use(null);
});

it('refuses a column definition with an unsafe identifier, an unsupported type or a select without options', function (array $tables): void {
    expect(fn () => ($this->registryOf)($tables)->for('widgets'))->toThrow(InvalidExtraColumnException::class);
})->with([
    'column key with sql' => [['widgets' => ['cost"; drop table x; --' => ['type' => 'text_short', 'label' => 'app.cost']]]],
    'upper case column key' => [['widgets' => ['CostCenter' => ['type' => 'text_short', 'label' => 'app.cost']]]],
    'table key with a path' => [['../widgets' => ['cost' => ['type' => 'text_short', 'label' => 'app.cost']]]],
    'relation type' => [['widgets' => ['cost' => ['type' => 'relation_has_many', 'label' => 'app.cost']]]],
    'unknown type' => [['widgets' => ['cost' => ['type' => 'script', 'label' => 'app.cost']]]],
    'unknown surface' => [['widgets' => ['cost' => ['type' => 'text_short', 'label' => 'app.cost', 'show_on' => ['everywhere']]]]],
    'select without options' => [['widgets' => ['tier' => ['type' => 'single_select', 'label' => 'app.tier']]]],
    'missing label' => [['widgets' => ['cost' => ['type' => 'text_short']]]],
]);

it('refuses an extra column that would make a protected or built-in attribute mass assignable', function (string $column): void {
    ($this->bind)(['widgets' => [$column => ['type' => 'text_short', 'label' => 'app.cost']]]);

    expect(fn () => ($this->widget)())->toThrow(InvalidExtraColumnException::class);
})->with(['tenant_id', 'status', 'name', 'id', 'created_at', 'deleted_at']);

it('takes only the configured form columns from the payload and validates them through the field type handler', function (): void {
    ($this->bind)(['widgets' => [
        'cost_center' => ['type' => 'text_short', 'label' => 'app.cost', 'rules' => ['max:8']],
        'tier' => ['type' => 'single_select', 'label' => 'app.tier', 'options' => ['gold' => 'app.gold', 'silver' => 'app.silver']],
        'internal_rank' => ['type' => 'number', 'label' => 'app.rank', 'show_on' => ['detail']],
    ]]);
    $input = new ExtraColumnInput(ExtraColumnRegistry::current(), app(FieldTypeRegistry::class));

    $values = $input->validated('widgets', ['extra_columns' => ['cost_center' => 'KST-1', 'tier' => 'gold', 'internal_rank' => 5, 'status' => 'paid', 'tenant_id' => 'foreign']]);
    $widget = ($this->widget)(['name' => 'Widget', ...$values]);

    expect($values)->toBe(['cost_center' => 'KST-1', 'tier' => 'gold'])
        ->and($widget->getAttributes())->toBe(['name' => 'Widget', 'cost_center' => 'KST-1', 'tier' => 'gold'])
        ->and(fn () => $input->validated('widgets', ['extra_columns' => ['tier' => 'platinum']]))->toThrow(ValidationException::class)
        ->and(fn () => $input->validated('widgets', ['extra_columns' => ['cost_center' => 'KST-123456']]))->toThrow(ValidationException::class);
});

it('requires a required row column on every row that sends its own extra columns, independent of the parent payload', function (): void {
    ($this->bind)(['widget_lines' => ['cost_center' => ['type' => 'text_short', 'label' => 'app.cost', 'required' => true]]]);
    $rules = (new RowExtraColumnInput(new ExtraColumnInput(ExtraColumnRegistry::current(), app(FieldTypeRegistry::class))))->rules('lines', 'widget_lines');
    $errorsOf = static fn (array $input): array => Validator::make($input, $rules)->errors()->keys();

    expect($errorsOf(['lines' => [['extra_columns' => ['cost_center' => 'KST-1']], ['extra_columns' => ['cost_center' => null]], ['extra_columns' => []]]]))
        ->toEqualCanonicalizing(['lines.1.extra_columns.cost_center', 'lines.2.extra_columns'])
        ->and($errorsOf(['extra_columns' => [], 'lines' => [['description' => 'Without extra columns']]]))->toBe([])
        ->and(fn () => (new ExtraColumnInput(ExtraColumnRegistry::current(), app(FieldTypeRegistry::class)))->validated('widget_lines', ['extra_columns' => []]))->toThrow(ValidationException::class);
});

it('hands the portal and the api only the columns released for them', function (): void {
    ($this->bind)(['widgets' => [
        'cost_center' => ['type' => 'text_short', 'label' => 'app.cost'],
        'portal_note' => ['type' => 'text_long', 'label' => 'app.note', 'show_on' => ['detail', 'portal']],
        'delivered_on' => ['type' => 'date', 'label' => 'app.delivered', 'show_on' => ['detail', 'api', 'portal']],
    ]]);

    $widget = ($this->widget)(['cost_center' => 'KST-1', 'portal_note' => 'Hello', 'delivered_on' => '2026-12-01']);

    expect($widget->extraColumnValues(ExtraColumnSurface::Portal))->toBe(['portal_note' => 'Hello', 'delivered_on' => '2026-12-01'])
        ->and($widget->extraColumnValues(ExtraColumnSurface::Api))->toBe(['cost_center' => 'KST-1', 'delivered_on' => '2026-12-01'])
        ->and($widget->extraColumnValues(ExtraColumnSurface::Detail, ExtraColumnSurface::Form, ExtraColumnSurface::List))->toBe(['cost_center' => 'KST-1', 'portal_note' => 'Hello', 'delivered_on' => '2026-12-01']);
});
