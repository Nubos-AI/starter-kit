<?php

declare(strict_types=1);

namespace App\Support\Api;

use App\Enums\Api\ApiAccessLevel;
use App\Exceptions\Reports\ReportNotExecutableException;
use App\Models\ObjectType;
use App\Models\Report;
use App\Support\Engine\ObjectTypeRegistry;
use App\Support\Reports\ReportLinkedFieldResolver;
use Laravel\Sanctum\PersonalAccessToken;

class ReportTokenScope
{
    public function __construct(
        private readonly ApiAbilityMap $abilityMap,
        private readonly ReportLinkedFieldResolver $linkedFields,
        private readonly ObjectTypeRegistry $objectTypes,
    ) {}

    public function mayRead(mixed $token, ?Report $report): bool
    {
        $objectType = $report?->objectType;

        if (!$token instanceof PersonalAccessToken
            || !$report instanceof Report
            || !$objectType instanceof ObjectType
            || !$this->abilityMap->satisfiesObjectType($token, $objectType, ApiAccessLevel::Read)) {
            return false;
        }

        if ($this->abilityMap->coversEveryObjectType(array_values($token->abilities ?? []), ApiAccessLevel::Read)) {
            return true;
        }

        foreach ([$report->group_by_field_key, $report->aggregation_field_key] as $fieldKey) {
            if ($fieldKey === null || !$this->linkedFields->isQualified($fieldKey)) {
                continue;
            }

            if (!$this->abilityMap->satisfiesObjectType($token, $this->linkedType($fieldKey, $objectType), ApiAccessLevel::Read)) {
                return false;
            }
        }

        return true;
    }

    private function linkedType(string $fieldKey, ObjectType $objectType): ?ObjectType
    {
        try {
            return $this->objectTypes->find($this->linkedFields->resolve($fieldKey, $objectType)->linkedObjectTypeId);
        } catch (ReportNotExecutableException) {
            return null;
        }
    }
}
