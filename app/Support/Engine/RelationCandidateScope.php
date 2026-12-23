<?php

declare(strict_types=1);

namespace App\Support\Engine;

use App\Enums\Engine\RelationDirection;
use App\Models\CustomRecord;
use App\Models\RecordLink;
use App\Models\RelationshipType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Validation\ValidationException;

class RelationCandidateScope
{
    public function scopeOf(RelationshipType $type): ?RelationshipType
    {
        if ($type->candidate_scope_relationship_type_id === null) {
            return null;
        }

        return RelationshipType::query()->whereKey($type->candidate_scope_relationship_type_id)->first();
    }

    public function scopedDirection(RelationshipType $type, RelationshipType $scope): ?RelationDirection
    {
        $touchesTo = $this->touches($scope, $type->to_object_type_id);
        $touchesFrom = $this->touches($scope, $type->from_object_type_id);

        if ($touchesTo === $touchesFrom) {
            return null;
        }

        return $touchesTo ? RelationDirection::Incoming : RelationDirection::Outgoing;
    }

    /**
     * @param  Builder<covariant Model>  $query
     */
    public function restrictCandidates(Builder $query, CustomRecord $record, RelationshipType $type, RelationDirection $direction): void
    {
        $resolved = $this->resolvedScope($type);

        if ($resolved === null) {
            return;
        }

        [$scope, $scopedDirection] = $resolved;

        $model = $query->getModel();
        $candidateKey = "{$model->getTable()}.{$model->getKeyName()}";

        if ($direction === $scopedDirection) {
            $this->restrictToAnchorBonds($query, $record, $scope, $candidateKey);

            return;
        }

        $this->restrictToAnchorsBondedWith($query, $record, $scope, $candidateKey);
    }

    /**
     * @throws ValidationException
     */
    public function assertLinkable(RelationshipType $type, Model $from, Model $to): void
    {
        $this->assertCandidateWithinScope($type, $from, $to);
        $this->assertScopeKeepsCounterparts($type, $from, $to);
    }

    /**
     * @throws ValidationException
     */
    private function assertCandidateWithinScope(RelationshipType $type, Model $from, Model $to): void
    {
        $resolved = $this->resolvedScope($type);

        if ($resolved === null) {
            return;
        }

        [$scope, $scopedDirection] = $resolved;

        $scoped = $scopedDirection === RelationDirection::Incoming ? $to : $from;
        $candidate = $scopedDirection === RelationDirection::Incoming ? $from : $to;
        $anchorIds = $this->anchorIdsOf($scope, (string) $scoped->getKey());

        if ($anchorIds === [] || $this->isBondedToAny((string) $candidate->getKey(), $anchorIds)) {
            return;
        }

        throw ValidationException::withMessages([
            'to_record_id' => __('i18n.backend.support.engine.relation_candidate_scope.candidate_outside_scope', [
                'scope' => $this->labelFrom($scope, $this->scopedObjectTypeId($type, $scopedDirection)),
            ]),
        ]);
    }

    /**
     * @throws ValidationException
     */
    private function assertScopeKeepsCounterparts(RelationshipType $scope, Model $from, Model $to): void
    {
        $scopedTypes = RelationshipType::query()
            ->where('candidate_scope_relationship_type_id', $scope->getKey())
            ->orderBy('id')
            ->get();

        foreach ($scopedTypes as $type) {
            $scopedDirection = $this->scopedDirection($type, $scope);

            if (!$scopedDirection instanceof RelationDirection) {
                continue;
            }

            $isFromScoped = $scope->from_object_type_id === $this->scopedObjectTypeId($type, $scopedDirection);
            $scoped = $isFromScoped ? $from : $to;
            $anchor = $isFromScoped ? $to : $from;
            $anchorIds = array_values(array_unique([...$this->anchorIdsOf($scope, (string) $scoped->getKey()), (string) $anchor->getKey()]));

            $hasStrandedCounterpart = RecordLink::query()
                ->where('relationship_type_id', $type->getKey())
                ->where($scopedDirection->ownColumn(), $scoped->getKey())
                ->pluck($scopedDirection->counterpartColumn())
                ->contains(fn (mixed $counterpartId): bool => !$this->isBondedToAny((string) $counterpartId, $anchorIds));

            if ($hasStrandedCounterpart) {
                throw ValidationException::withMessages([
                    'to_record_id' => __('i18n.backend.support.engine.relation_candidate_scope.scope_excludes_linked_record', [
                        'relationship' => $scopedDirection === RelationDirection::Incoming ? $type->inverse_name : $type->name,
                    ]),
                ]);
            }
        }
    }

    /**
     * @param  Builder<covariant Model>  $query
     */
    private function restrictToAnchorBonds(Builder $query, CustomRecord $record, RelationshipType $scope, string $candidateKey): void
    {
        $anchorIds = $this->anchorIdsOf($scope, (string) $record->getKey());

        if ($anchorIds === []) {
            return;
        }

        $query->whereExists(
            static function (QueryBuilder $bond) use ($record, $anchorIds, $candidateKey): void {
                $bond->selectRaw('1')
                    ->from('record_links as bond_links')
                    ->where('bond_links.tenant_id', $record->tenant_id)
                    ->where(static function (QueryBuilder $pair) use ($anchorIds, $candidateKey): void {
                        self::bondPair($pair, 'bond_links.', $anchorIds, $candidateKey, true);
                    });
            },
        );
    }

    /**
     * @param  Builder<covariant Model>  $query
     */
    private function restrictToAnchorsBondedWith(Builder $query, CustomRecord $record, RelationshipType $scope, string $candidateKey): void
    {
        $recordId = (string) $record->getKey();

        $scopeLinks = static fn (QueryBuilder $links): QueryBuilder => $links->selectRaw('1')
            ->from('record_links as scope_links')
            ->where('scope_links.tenant_id', $record->tenant_id)
            ->where('scope_links.relationship_type_id', $scope->getKey());

        $scopeLinksOfCandidate = static fn (QueryBuilder $links): QueryBuilder => $scopeLinks($links)
            ->where(static fn (QueryBuilder $ends): QueryBuilder => $ends
                ->whereColumn('scope_links.from_record_id', $candidateKey)
                ->orWhereColumn('scope_links.to_record_id', $candidateKey));

        $bondedToAnchor = static fn (string $anchorColumn): callable => static fn (QueryBuilder $bond): QueryBuilder => $bond->selectRaw('1')
            ->from('record_links as bond_links')
            ->where('bond_links.tenant_id', $record->tenant_id)
            ->where(static function (QueryBuilder $pair) use ($recordId, $anchorColumn): void {
                self::bondPair($pair, 'bond_links.', $recordId, $anchorColumn, true);
            });

        $query->where(static fn (Builder $scoped): Builder => $scoped
            ->whereNotExists(static function (QueryBuilder $links) use ($scopeLinksOfCandidate): void {
                $scopeLinksOfCandidate($links);
            })
            ->orWhereExists(static function (QueryBuilder $links) use ($scopeLinks, $candidateKey, $bondedToAnchor): void {
                $scopeLinks($links)
                    ->whereColumn('scope_links.from_record_id', $candidateKey)
                    ->whereExists($bondedToAnchor('scope_links.to_record_id'));
            })
            ->orWhereExists(static function (QueryBuilder $links) use ($scopeLinks, $candidateKey, $bondedToAnchor): void {
                $scopeLinks($links)
                    ->whereColumn('scope_links.to_record_id', $candidateKey)
                    ->whereExists($bondedToAnchor('scope_links.from_record_id'));
            }));
    }

    /**
     * @return list<string>
     */
    private function anchorIdsOf(RelationshipType $scope, string $recordId): array
    {
        return array_values(RecordLink::query()
            ->where('relationship_type_id', $scope->getKey())
            ->where(static fn (Builder $ends): Builder => $ends
                ->where('from_record_id', $recordId)
                ->orWhere('to_record_id', $recordId))
            ->get(['from_record_id', 'to_record_id'])
            ->map(static fn (RecordLink $link): string => (string) ($link->from_record_id === $recordId ? $link->to_record_id : $link->from_record_id))
            ->unique()
            ->values()
            ->all());
    }

    /**
     * @param  list<string>  $anchorIds
     */
    private function isBondedToAny(string $recordId, array $anchorIds): bool
    {
        return RecordLink::query()
            ->where(static function (Builder $pair) use ($anchorIds, $recordId): void {
                self::bondPair($pair, '', $anchorIds, $recordId, false);
            })
            ->exists();
    }

    /**
     * @param  QueryBuilder|Builder<covariant Model>  $pair
     * @param  list<string>|string  $anchors
     */
    private static function bondPair(QueryBuilder|Builder $pair, string $prefix, array|string $anchors, string $counterpart, bool $isCounterpartColumn): void
    {
        $pair->where(static function (QueryBuilder|Builder $outgoing) use ($prefix, $anchors, $counterpart, $isCounterpartColumn): void {
            self::bondEnd($outgoing, "{$prefix}from_record_id", $anchors, "{$prefix}to_record_id", $counterpart, $isCounterpartColumn);
        })->orWhere(static function (QueryBuilder|Builder $incoming) use ($prefix, $anchors, $counterpart, $isCounterpartColumn): void {
            self::bondEnd($incoming, "{$prefix}to_record_id", $anchors, "{$prefix}from_record_id", $counterpart, $isCounterpartColumn);
        });
    }

    /**
     * @param  QueryBuilder|Builder<covariant Model>  $end
     * @param  list<string>|string  $anchors
     */
    private static function bondEnd(QueryBuilder|Builder $end, string $anchorColumn, array|string $anchors, string $counterpartColumn, string $counterpart, bool $isCounterpartColumn): void
    {
        if (is_array($anchors)) {
            $end->whereIn($anchorColumn, $anchors);
        } else {
            $end->where($anchorColumn, $anchors);
        }

        if ($isCounterpartColumn) {
            $end->whereColumn($counterpartColumn, $counterpart);

            return;
        }

        $end->where($counterpartColumn, $counterpart);
    }

    /**
     * @return array{0: RelationshipType, 1: RelationDirection}|null
     */
    private function resolvedScope(RelationshipType $type): ?array
    {
        $scope = $this->scopeOf($type);
        $scopedDirection = $scope instanceof RelationshipType ? $this->scopedDirection($type, $scope) : null;

        if (!$scope instanceof RelationshipType || !$scopedDirection instanceof RelationDirection) {
            return null;
        }

        return [$scope, $scopedDirection];
    }

    private function scopedObjectTypeId(RelationshipType $type, RelationDirection $scopedDirection): string
    {
        return $scopedDirection === RelationDirection::Incoming ? $type->to_object_type_id : $type->from_object_type_id;
    }

    private function touches(RelationshipType $scope, string $objectTypeId): bool
    {
        return $scope->from_object_type_id === $objectTypeId || $scope->to_object_type_id === $objectTypeId;
    }

    private function labelFrom(RelationshipType $scope, string $objectTypeId): string
    {
        return $scope->from_object_type_id === $objectTypeId ? $scope->name : $scope->inverse_name;
    }
}
