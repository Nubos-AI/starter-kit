<?php

declare(strict_types=1);

namespace App\Actions\Engine;

use App\Models\RelationshipType;
use App\Support\Engine\RelationshipEndpointGuard;
use App\Support\ExtraColumns\ExtraColumnInput;
use App\Traits\Engine\ValidatesRelationshipTypeInput;
use Illuminate\Validation\ValidationException;

class UpdateRelationshipTypeAction
{
    use ValidatesRelationshipTypeInput;

    public function __construct(
        private readonly RelationshipEndpointGuard $endpointGuard,
        private readonly ExtraColumnInput $extraColumns,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function execute(RelationshipType $relationshipType, array $input): RelationshipType
    {
        $this->guardHierarchyCarrier($relationshipType);

        $table = $relationshipType->getTable();
        $validated = $this->validatedRelationshipTypeInput($input, $this->extraColumns->rules($table), $this->extraColumns->attributes($table));

        $this->endpointGuard->assertUsable($validated);

        $relationshipType->fill([
            ...$this->relationshipTypeAttributes($validated),
            ...$this->extraColumns->values($table, $validated),
        ]);
        $relationshipType->save();

        return $relationshipType;
    }

    /**
     * @throws ValidationException
     */
    private function guardHierarchyCarrier(RelationshipType $relationshipType): void
    {
        if (!$relationshipType->is_hierarchy) {
            return;
        }

        throw ValidationException::withMessages([
            'relationship_type' => __('i18n.backend.actions.engine.update_relationship_type_action.this_relationship_type_carries_a_hierarchy_and_is_managed'),
        ]);
    }
}
