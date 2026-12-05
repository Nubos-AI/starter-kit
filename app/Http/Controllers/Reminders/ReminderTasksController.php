<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reminders;

use App\Actions\Reminders\BulkDeleteReminderTasksAction;
use App\Actions\Reminders\CompleteReminderTaskAction;
use App\Actions\Reminders\CreateReminderTaskAction;
use App\Actions\Reminders\DeleteReminderTaskAction;
use App\Actions\Reminders\UpdateReminderTaskAction;
use App\Http\Controllers\Abstracts\Controller;
use App\Http\Resources\ReminderTaskResource;
use App\Models\CustomRecord;
use App\Models\ReminderTask;
use App\Models\User;
use App\Support\Links\SourceLinkCatalog;
use App\Support\Recurrence\RecurrenceRuleValidator;
use App\Support\Reminders\ReminderAuthority;
use App\Traits\Http\RespondsWithValidationErrors;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class ReminderTasksController extends Controller
{
    use RespondsWithValidationErrors;

    public function __construct(
        private readonly CreateReminderTaskAction $createReminderTaskAction,
        private readonly UpdateReminderTaskAction $updateReminderTaskAction,
        private readonly CompleteReminderTaskAction $completeReminderTaskAction,
        private readonly DeleteReminderTaskAction $deleteReminderTaskAction,
        private readonly BulkDeleteReminderTasksAction $bulkDeleteReminderTasks,
        private readonly ReminderAuthority $reminderAuthority,
        private readonly SourceLinkCatalog $sourceLinkCatalog,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', ReminderTask::class);

        $user = $this->actingUser($request);

        try {
            $this->reminderAuthority->assertMayLinkRecord($user, $request->input('record_id'));

            $reminder = $this->createReminderTaskAction->execute($request->all());
        } catch (ValidationException $exception) {
            return $this->validationResponse($exception);
        }

        return $this->reminderResponse($request, $reminder, 201);
    }

    public function update(Request $request, ReminderTask $reminder): JsonResponse
    {
        $this->authorizeReminder($request, $reminder);

        try {
            $updated = $this->updateReminderTaskAction->execute($reminder, $request->all());
        } catch (ValidationException $exception) {
            return $this->validationResponse($exception);
        }

        return $this->reminderResponse($request, $updated);
    }

    public function complete(Request $request, ReminderTask $reminder): JsonResponse
    {
        $this->authorizeReminder($request, $reminder);

        $completed = $this->completeReminderTaskAction->execute($reminder);

        return $this->reminderResponse($request, $completed);
    }

    public function destroy(Request $request, ReminderTask $reminder): JsonResponse
    {
        $this->authorizeReminder($request, $reminder);

        try {
            $this->deleteReminderTaskAction->execute($reminder, $request->only(RecurrenceRuleValidator::$scopeFields));
        } catch (ValidationException $exception) {
            return $this->validationResponse($exception);
        }

        return new JsonResponse(status: 204);
    }

    public function bulkDestroy(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ReminderTask::class);

        $user = $this->actingUser($request);

        try {
            $deleted = $this->bulkDeleteReminderTasks->execute($user, $request->all());
        } catch (ValidationException $exception) {
            return $this->validationResponse($exception);
        }

        return new JsonResponse(['deleted' => $deleted->count()]);
    }

    public function myOpen(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', ReminderTask::class);

        $user = $this->actingUser($request);

        $reminders = ReminderTask::query()
            ->with(['reminderType', 'record' => fn ($query) => $query->withTrashed(), 'owner', 'assignee'])
            ->openForUser($user)
            ->get();

        return $this->reminderCollection($user, $reminders);
    }

    public function forRecord(Request $request, string $record): AnonymousResourceCollection
    {
        $customRecord = $this->authorizeRecordView($request, $record);
        $user = $this->actingUser($request);

        $reminders = ReminderTask::query()
            ->with(['reminderType', 'record' => fn ($query) => $query->withTrashed(), 'owner', 'assignee'])
            ->where('record_id', $customRecord->getKey())
            ->orderBy('due_at')
            ->get();

        return $this->reminderCollection($user, $reminders);
    }

    private function authorizeRecordView(Request $request, string $id): CustomRecord
    {
        $record = CustomRecord::query()
            ->with('objectType')
            ->whereKey($id)
            ->firstOrFail();

        if ($this->actingUser($request)->cannot('view', $record)) {
            throw new AuthorizationException(__('i18n.backend.http.controllers.reminders.reminder_tasks_controller.you_may_not_view_this_record'));
        }

        return $record;
    }

    private function authorizeReminder(Request $request, ReminderTask $reminder): void
    {
        $user = $this->actingUser($request);

        if (!$this->reminderAuthority->manages($user, $reminder)) {
            throw new AuthorizationException(__('i18n.backend.http.controllers.reminders.reminder_tasks_controller.you_do_not_have_permission_for_this_reminder'));
        }
    }

    private function reminderResponse(Request $request, ReminderTask $reminder, int $status = 200): JsonResponse
    {
        $links = $this->sourceLinkCatalog->linksOf($this->actingUser($request), $reminder);

        return new JsonResponse(
            ['data' => ReminderTaskResource::make($reminder)->withLinks($links)->resolve($request)],
            $status,
        );
    }

    /**
     * @param  Collection<int, ReminderTask>  $reminders
     */
    private function reminderCollection(User $user, Collection $reminders): AnonymousResourceCollection
    {
        $links = $this->sourceLinkCatalog->linksFor($user, $reminders);

        return ReminderTaskResource::collection(
            $reminders->map(fn (ReminderTask $reminder): ReminderTaskResource => ReminderTaskResource::withLinksFrom($reminder, $links)),
        );
    }
}
