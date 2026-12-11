<?php

declare(strict_types=1);

namespace App\Http\Controllers\Engine;

use App\Actions\Engine\PurgeRecordAction;
use App\Actions\Engine\RestoreRecordAction;
use App\Enums\Engine\ObjectTypeCapability;
use App\Http\Controllers\Abstracts\Controller;
use App\Models\CustomRecord;
use App\Models\ObjectType;
use App\Models\User;
use App\Support\Engine\ObjectTypeCapabilityGuard;
use App\Support\Engine\RecordTitleResolver;
use App\Support\Trash\PurgeDeadline;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class TrashController extends Controller
{
    private int $perPage = 25;

    public function __construct(
        private readonly RestoreRecordAction $restoreRecordAction,
        private readonly PurgeRecordAction $purgeRecordAction,
        private readonly PurgeDeadline $purgeDeadline,
        private readonly ObjectTypeCapabilityGuard $capabilities,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', CustomRecord::class);

        $user = $this->actingUser($request);

        $page = CustomRecord::onlyTrashed()
            ->whereIn('object_type_id', $this->trashableObjectTypeIds($user))
            ->with('objectType')
            ->orderByDesc('deleted_at')
            ->orderByDesc('id')
            ->paginate($this->perPage);

        return Inertia::render('trash/Index', [
            'records' => array_map(
                fn (CustomRecord $record): array => $this->rowPayload($record, $user),
                $page->items(),
            ),
            'pagination' => [
                'currentPage' => $page->currentPage(),
                'lastPage' => $page->lastPage(),
                'perPage' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    /**
     * @throws Throwable
     */
    public function restore(Request $request, string $id): RedirectResponse
    {
        $record = $this->authorizeTrashedRecord($request, $id, 'restore');

        $this->restoreRecordAction->execute($record);

        return to_route('engine.trash.index');
    }

    /**
     * @throws Throwable
     */
    public function destroy(Request $request, string $id): HttpResponse
    {
        $record = $this->authorizeTrashedRecord($request, $id, 'forceDelete');

        $this->purgeRecordAction->execute($record);

        return response()->noContent();
    }

    /**
     * @throws Throwable
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        $this->authorize('viewAny', CustomRecord::class);

        $validated = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['string'],
        ]);

        /** @var list<string> $ids */
        $ids = array_values($validated['ids']);

        $records = array_map(
            fn (string $id): CustomRecord => $this->authorizeTrashedRecord($request, $id, 'forceDelete'),
            $ids,
        );

        foreach ($records as $record) {
            $this->purgeRecordAction->execute($record);
        }

        return to_route('engine.trash.index');
    }

    /**
     * @throws AuthorizationException
     */
    private function authorizeTrashedRecord(Request $request, string $id, string $ability): CustomRecord
    {
        $user = $this->actingUser($request);
        $record = CustomRecord::onlyTrashed()->whereKey($id)->firstOrFail();
        $objectType = $record->objectType;

        abort_unless($objectType instanceof ObjectType, 404);

        $this->capabilities->assertSupports($objectType, ObjectTypeCapability::Trash);

        if ($user->cannot('view', $record) || $user->cannot($ability, $record)) {
            throw new AuthorizationException(__('i18n.backend.http.controllers.engine.trash_controller.you_do_not_have_permission_for_this_deleted_record'));
        }

        return $record;
    }

    /**
     * @return list<string>
     */
    private function trashableObjectTypeIds(User $user): array
    {
        return array_values(ObjectType::query()
            ->get()
            ->filter(fn (ObjectType $objectType): bool => $user->hasPermission("{$objectType->slug}.view")
                && $this->capabilities->supports($objectType, ObjectTypeCapability::Trash))
            ->map(static fn (ObjectType $objectType): string => (string) $objectType->getKey())
            ->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function rowPayload(CustomRecord $record, User $user): array
    {
        return [
            'id' => (string) $record->getKey(),
            'objectTypeName' => $record->objectType->label,
            'objectTypeSlug' => $record->objectType->slug,
            'recordNumber' => $record->record_number,
            'title' => RecordTitleResolver::forRequest()->titleFor($user, $record),
            'deletionReason' => $record->deletion_reason,
            'deletedAt' => $record->deleted_at?->toISOString(),
            'purgeOn' => $this->purgeDeadline->for($record)?->toDateString(),
            'canRestore' => $user->can('restore', $record),
            'canDelete' => $user->can('forceDelete', $record),
        ];
    }
}
