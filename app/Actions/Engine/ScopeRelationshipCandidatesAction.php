<?php

declare(strict_types=1);

namespace App\Actions\Engine;

use App\Models\RelationshipType;
use App\Support\Engine\RelationCandidateScope;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ScopeRelationshipCandidatesAction
{
    public function __construct(private readonly RelationCandidateScope $candidateScope) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function execute(RelationshipType $relationshipType, array $input): RelationshipType
    {
        $validated = Validator::make($input, [
            'candidate_scope_relationship_type_id' => [
                'nullable',
                'string',
                'ulid',
                Rule::notIn([(string) $relationshipType->getKey()]),
                Rule::exists('relationship_types', 'id')
                    ->where('tenant_id', (string) TenantContext::currentId())
                    ->whereNull('deleted_at'),
            ],
        ])->validate();

        $scopeId = $validated['candidate_scope_relationship_type_id'] ?? null;
        $scope = is_string($scopeId) ? RelationshipType::query()->whereKey($scopeId)->firstOrFail() : null;

        if ($scope instanceof RelationshipType && $this->candidateScope->scopedDirection($relationshipType, $scope) === null) {
            throw ValidationException::withMessages([
                'candidate_scope_relationship_type_id' => __('i18n.backend.actions.engine.scope_relationship_candidates_action.the_scope_must_share_exactly_one_object_type'),
            ]);
        }

        $relationshipType->update(['candidate_scope_relationship_type_id' => $scope?->getKey()]);

        Log::info('Relationship candidate scope set.', [
            'tenant_id' => $relationshipType->tenant_id,
            'relationship_type_id' => (string) $relationshipType->getKey(),
            'candidate_scope_relationship_type_id' => $scope?->getKey(),
        ]);

        return $relationshipType;
    }
}
