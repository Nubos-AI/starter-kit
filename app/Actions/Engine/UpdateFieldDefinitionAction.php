<?php

declare(strict_types=1);

namespace App\Actions\Engine;

use App\Actions\Formulas\StartFormulaBackfillAction;
use App\Enums\CustomFields\FieldType;
use App\Handlers\CustomFields\RelationFieldHandler;
use App\Models\CustomRecord;
use App\Models\FieldDefinition;
use App\Support\Engine\ComputedDependencyWriter;
use App\Support\Engine\FieldDependencyGraphGuard;
use App\Support\Engine\FieldIndexingRules;
use App\Support\Engine\FieldMaintenanceRequester;
use App\Support\Engine\MoneyFieldConfigValidator;
use App\Support\Engine\RecordSearchText;
use App\Support\Engine\RollupDependencyWriter;
use App\Support\Engine\RollupFieldConfigValidator;
use App\Support\Engine\SelectFieldConfigValidator;
use App\Support\Engine\SystemObjectTypeGuard;
use App\Support\Engine\ValidationRegexGuard;
use App\Support\ExtraColumns\ExtraColumnInput;
use App\Support\Formulas\FormulaFieldConfigValidator;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class UpdateFieldDefinitionAction
{
    /** @var list<string> */
    private array $indexRelevantKeys = [
        'is_sortable',
        'is_filterable',
        'is_searchable',
        'is_encrypted',
        'is_translatable',
    ];

    public function __construct(
        private readonly FieldDependencyGraphGuard $dependencyGraphGuard,
        private readonly FormulaFieldConfigValidator $formulaConfigValidator,
        private readonly ComputedDependencyWriter $computedDependencyWriter,
        private readonly StartFormulaBackfillAction $startFormulaBackfillAction,
        private readonly RollupFieldConfigValidator $rollupConfigValidator,
        private readonly RollupDependencyWriter $rollupDependencyWriter,
        private readonly FieldMaintenanceRequester $fieldMaintenance,
        private readonly RelationFieldHandler $relationFieldHandler,
        private readonly SelectFieldConfigValidator $selectConfigValidator,
        private readonly SystemObjectTypeGuard $systemObjectTypeGuard,
        private readonly FieldIndexingRules $indexingRules,
        private readonly MoneyFieldConfigValidator $moneyConfigValidator,
        private readonly RecordSearchText $searchText,
        private readonly RebuildRecordSearchTextAction $rebuildSearchText,
        private readonly ValidationRegexGuard $regexGuard,
        private readonly ExtraColumnInput $extraColumns,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws Throwable
     */
    public function execute(FieldDefinition $field, array $input): FieldDefinition
    {
        $this->systemObjectTypeGuard->assertFieldIsManageable($field);

        $table = $field->getTable();

        $validated = Validator::make(
            $input,
            [
                'field_group_id' => [
                    'sometimes',
                    'nullable',
                    'string',
                    Rule::exists('field_groups', 'id')
                        ->where('object_type_id', $field->object_type_id)
                        ->where('tenant_id', (string) TenantContext::currentId())
                        ->whereNull('deleted_at'),
                ],
                'is_required' => ['sometimes', 'boolean'],
                'is_unique' => ['sometimes', 'boolean'],
                'is_searchable' => ['sometimes', 'boolean'],
                'is_translatable' => ['sometimes', 'boolean'],
                'is_encrypted' => ['sometimes', 'boolean'],
                'is_sortable' => ['sometimes', 'boolean'],
                'is_filterable' => ['sometimes', 'boolean'],
                'is_default_column' => ['sometimes', 'boolean'],
                ...config('modules.fields.update_rules', []),
                'list_position' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:2147483647'],
                'config' => ['sometimes', 'array'],
                'validation_rules' => ['sometimes', 'nullable', 'array', $this->regexGuard->rule()],
                'default_value' => ['sometimes', 'nullable', 'array'],
                'i18n_labels' => ['sometimes', 'nullable', 'array'],
                'i18n_descriptions' => ['sometimes', 'nullable', 'array'],
                ...$this->extraColumns->rules($table),
            ],
            [],
            $this->extraColumns->attributes($table),
        )->validate();

        $validated = [
            ...Arr::except($validated, [ExtraColumnInput::$payloadKey]),
            ...$this->extraColumns->values($table, $validated),
        ];

        $this->indexingRules->assertEncryptionIsCompatible(
            (bool) ($validated['is_encrypted'] ?? $field->is_encrypted),
            (bool) ($validated['is_sortable'] ?? $field->is_sortable),
            (bool) ($validated['is_filterable'] ?? $field->is_filterable),
            (bool) ($validated['is_unique'] ?? $field->is_unique),
        );

        $this->assertEncryptionKeepsStoredValuesReadable($field, $validated);

        $changesConfiguration = array_key_exists('config', $validated);
        $originalConfig = $field->config ?? [];
        $originalFormula = $changesConfiguration ? $this->formulaOf($field) : null;

        if ($changesConfiguration) {
            $this->assertConfigurationIsSupported($field->field_type);
        }

        $changesIndexes = array_intersect($this->indexRelevantKeys, array_keys($validated)) !== [];
        $wasSearchable = $this->searchText->isSearchable($field);

        return DB::transaction(function () use (
            $field,
            $validated,
            $changesConfiguration,
            $changesIndexes,
            $originalConfig,
            $originalFormula,
            $wasSearchable,
        ): FieldDefinition {
            $field->update($validated);

            $backfillsRollups = $changesConfiguration && $this->applyConfiguration($field, $originalConfig, $originalFormula);

            if (!$changesIndexes) {
                $this->fieldMaintenance->request($field, false, $backfillsRollups);

                return $field;
            }

            $objectType = $field->objectType()->firstOrFail();

            $this->fieldMaintenance->request($field, $objectType->isGeneric(), $backfillsRollups);

            if ($this->searchText->isSearchable($field) !== $wasSearchable) {
                $this->rebuildSearchText->execute($objectType);
            }

            return $field;
        });
    }

    /**
     * @throws ValidationException
     */
    private function assertConfigurationIsSupported(FieldType $fieldType): void
    {
        $supported = [
            FieldType::Money,
            FieldType::Computed,
            FieldType::Rollup,
            FieldType::SingleSelect,
            FieldType::MultiSelect,
            FieldType::RelationHasMany,
            FieldType::RelationManyToMany,
        ];

        if (!in_array($fieldType, $supported, true)) {
            throw ValidationException::withMessages([
                'config' => __('i18n.backend.actions.engine.update_field_definition_action.only_calculated_rollup_selection_and_relationship_fields_have_a'),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $originalConfig
     *
     * @throws Throwable
     */
    private function applyConfiguration(FieldDefinition $field, array $originalConfig, ?string $originalFormula): bool
    {
        if ($field->field_type === FieldType::Money) {
            $this->moneyConfigValidator->validate($field);

            return false;
        }

        if ($field->field_type === FieldType::Rollup) {
            $configuration = $this->rollupConfigValidator->validate($field);

            $this->dependencyGraphGuard->guardAcyclic($field);
            $this->rollupDependencyWriter->rewriteEdges($field, $configuration);

            return true;
        }

        if ($field->field_type === FieldType::Computed) {
            $formula = $this->formulaConfigValidator->validate($field);

            $this->dependencyGraphGuard->guardAcyclic($field);
            $this->computedDependencyWriter->rewriteEdges($field, $formula);

            if ($this->formulaOf($field) !== $originalFormula) {
                $this->startFormulaBackfillAction->execute($field);
            }

            return false;
        }

        if (in_array($field->field_type, [FieldType::RelationHasMany, FieldType::RelationManyToMany], true)) {
            $this->relationFieldHandler->validateConfig($field);

            return false;
        }

        $this->selectConfigValidator->validate($field, $originalConfig);

        return false;
    }

    private function formulaOf(FieldDefinition $field): ?string
    {
        $formula = $field->config['formula'] ?? null;

        return is_string($formula) ? $formula : null;
    }

    /**
     * @param  array<string, mixed>  $validated
     *
     * @throws ValidationException
     */
    private function assertEncryptionKeepsStoredValuesReadable(FieldDefinition $field, array $validated): void
    {
        if (!array_key_exists('is_encrypted', $validated) || (bool) $validated['is_encrypted'] === $field->is_encrypted) {
            return;
        }

        $holdsValues = CustomRecord::query()
            ->withoutGlobalScopes()
            ->ofType($field->object_type_id)
            ->whereNotNull("data->{$field->key}")
            ->exists();

        if ($holdsValues) {
            throw ValidationException::withMessages([
                'is_encrypted' => __('i18n.backend.actions.engine.update_field_definition_action.encryption_cannot_change_while_records_hold_values'),
            ]);
        }
    }
}
