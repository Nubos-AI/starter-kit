<?php

declare(strict_types=1);

namespace App\Http\Controllers\Engine;

use App\Enums\Watchers\WatcherSource;
use App\Http\Controllers\Abstracts\Controller;
use App\Http\Resources\FieldDefinitionResource;
use App\Http\Resources\RecordResource;
use App\Models\CustomRecord;
use App\Models\FieldDefinition;
use App\Models\ObjectType;
use App\Models\RecordMerge;
use App\Models\RecordWatcher;
use App\Models\RelationshipType;
use App\Models\User;
use App\Support\Aging\AgingEvaluator;
use App\Support\Authorization\FieldVisibilityResolver;
use App\Support\Engine\FieldGroupPresenter;
use App\Support\Engine\ObjectTypePresenter;
use App\Support\Engine\RecordRouteResolver;
use App\Support\Modules\RecordExtensions;
use App\Support\Modules\UiModuleRegistry;
use App\Support\Preferences\UserPreferenceResolver;
use App\Support\Trash\PurgeDeadline;
use App\Support\Users\UserOptionPresenter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RecordsController extends Controller
{
    public function __construct(
        private readonly UserOptionPresenter $userOptions,
        private readonly RecordRouteResolver $recordRouteResolver,
        private readonly AgingEvaluator $agingEvaluator,
        private readonly FieldGroupPresenter $fieldGroupPresenter,
        private readonly UserPreferenceResolver $preferences,
        private readonly PurgeDeadline $purgeDeadline,
        private readonly ObjectTypePresenter $objectTypePresenter,
        private readonly RecordExtensions $extensions,
        private readonly UiModuleRegistry $uiModules,
    ) {}

    public function create(Request $request, ObjectType $objectType): Response
    {
        $this->authorize('create', [CustomRecord::class, $objectType]);

        $objectType->load('fieldDefinitions');

        $user = $this->actingUser($request);

        return Inertia::render('records/Form', [
            'mode' => 'create',
            'objectType' => $this->objectTypePayload($objectType),
            ...$this->fieldPayload($objectType),
            'fieldGroups' => $this->fieldGroupPresenter->payload($objectType),
            'record' => null,
            ...$this->extensions->form($objectType, $user),
            ...$this->uiModules->objectTypeProps($user, $objectType),
            'hasRelationships' => $this->hasRelationships($objectType),
            'preference' => $this->preferences->objectTypeSlice(
                $user,
                (string) $objectType->getKey(),
            ),
        ]);
    }

    public function edit(Request $request, string $record): Response
    {
        $model = $this->authorizeEdit($request, $record);

        return Inertia::render('records/Form', array_merge(
            $this->recordPagePayload($model, $this->actingUser($request)),
            ['mode' => 'edit'],
        ));
    }

    public function show(Request $request, string $record): Response
    {
        $model = $this->authorizeView($request, $record);

        return Inertia::render('records/Form', array_merge(
            $this->recordPagePayload($model, $this->actingUser($request)),
            ['mode' => 'edit'],
        ));
    }

    private function authorizeEdit(Request $request, string $record): CustomRecord
    {
        $user = $this->actingUser($request);
        $model = $this->resolveRecord($record);

        if ($model->trashed()) {
            throw new ModelNotFoundException;
        }

        if ($user->cannot('view', $model) || $user->cannot('update', $model)) {
            throw new AuthorizationException(__('i18n.backend.http.controllers.engine.records_controller.you_may_not_edit_this_record'));
        }

        return $model;
    }

    private function authorizeView(Request $request, string $record): CustomRecord
    {
        $model = $this->resolveRecord($record);

        if ($this->actingUser($request)->cannot('view', $model)) {
            throw new AuthorizationException(__('i18n.backend.http.controllers.engine.records_controller.you_may_not_view_this_record'));
        }

        return $model;
    }

    /**
     * @return array<string, mixed>
     */
    private function recordPagePayload(CustomRecord $record, User $user): array
    {
        $suppliedFieldKeys = array_map(strval(...), array_keys($this->extensions->suppliedValues($record)));

        return [
            'objectType' => $this->objectTypePayload($record->objectType),
            ...$this->fieldPayload($record->objectType, $suppliedFieldKeys),
            'fieldGroups' => $this->fieldGroupPresenter->payload($record->objectType),
            'record' => RecordResource::make($this->withAging($record, $user))->omitting($suppliedFieldKeys),
            ...$this->extensions->form($record->objectType, $user, $record),
            ...$this->uiModules->objectTypeProps($user, $record->objectType),
            'trashed' => $record->trashed(),
            'canUpdate' => !$record->trashed() && $user->can('update', $record),
            'canPurge' => $record->trashed() && $user->can('forceDelete', $record),
            'purgeOn' => $record->trashed() ? $this->purgeDeadline->for($record)?->toDateString() : null,
            'deletionReason' => $record->deletion_reason,
            'collaborators' => $this->collaboratorOptions($record),
            'hasRelationships' => $this->hasRelationships($record->objectType),
            'preference' => $this->preferences->objectTypeSlice(
                $user,
                (string) $record->objectType->getKey(),
            ),
            'undoableMerge' => $this->undoableMerge($record, $user),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function undoableMerge(CustomRecord $record, User $user): ?array
    {
        if (!$user->can('merge', $record)) {
            return null;
        }

        $merge = RecordMerge::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $record->tenant_id)
            ->where('target_record_id', $record->getKey())
            ->whereNull('undone_at')
            ->orderByDesc('created_at')
            ->first();

        if (!$merge instanceof RecordMerge) {
            return null;
        }

        $windowDays = (int) config('engine.merge.undo_window_days');
        $mergedAt = $merge->created_at;
        $undoableUntil = $windowDays > 0 && $mergedAt !== null
            ? $mergedAt->copy()->addDays($windowDays)
            : null;

        if ($undoableUntil !== null && $undoableUntil->isPast()) {
            return null;
        }

        return [
            'id' => (string) $merge->getKey(),
            'sourceId' => $merge->source_record_id,
            'mergedAt' => $mergedAt?->toISOString(),
            'undoableUntil' => $undoableUntil?->toISOString(),
        ];
    }

    private function hasRelationships(ObjectType $objectType): bool
    {
        return RelationshipType::query()
            ->where('from_object_type_id', $objectType->getKey())
            ->orWhere('to_object_type_id', $objectType->getKey())
            ->exists();
    }

    private function withAging(CustomRecord $record, User $user): CustomRecord
    {
        $objectType = $record->objectType;

        $query = CustomRecord::query()->withTrashed()->whereKey($record->getKey());

        $expressions = $this->agingEvaluator->select(
            $query,
            $objectType,
            FieldVisibilityResolver::forRequest()->readableFields($user, $objectType),
        );

        if ($expressions === []) {
            return $record;
        }

        $rows = $query->get();

        $this->agingEvaluator->attachRuleNames($rows);

        return $rows->first() ?? $record;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function collaboratorOptions(CustomRecord $record): array
    {
        $users = RecordWatcher::query()
            ->where('record_id', $record->getKey())
            ->where('source', WatcherSource::Collaborator)
            ->with('user')
            ->get()
            ->map(static fn (RecordWatcher $watcher): ?User => $watcher->user)
            ->filter()
            ->values();

        return $this->userOptions->presentMany($users);
    }

    private function resolveRecord(string $id): CustomRecord
    {
        return $this->recordRouteResolver->resolve($id, withTrashed: true);
    }

    /**
     * @param  list<string>  $suppliedFieldKeys
     * @return array{fieldDefinitions: array<int, array<string, mixed>>, relocatedFields: array<int, array<string, mixed>>}
     */
    private function fieldPayload(ObjectType $objectType, array $suppliedFieldKeys = []): array
    {
        $relocatedFieldKeys = $this->extensions->relocatedFieldKeys($objectType);

        [$relocated, $remaining] = $objectType->fieldDefinitions
            ->reject(static fn (FieldDefinition $field): bool => in_array($field->key, $suppliedFieldKeys, true))
            ->sortBy('id')
            ->partition(static fn (FieldDefinition $field): bool => in_array($field->key, $relocatedFieldKeys, true));

        return [
            'fieldDefinitions' => FieldDefinitionResource::collection($remaining->values())->resolve(),
            'relocatedFields' => FieldDefinitionResource::collection($relocated->values())->resolve(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function objectTypePayload(ObjectType $objectType): array
    {
        return $this->objectTypePresenter->summary($objectType);
    }
}
