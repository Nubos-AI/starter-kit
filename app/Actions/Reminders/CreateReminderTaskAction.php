<?php

declare(strict_types=1);

namespace App\Actions\Reminders;

use App\Enums\Timeline\ReminderEventState;
use App\Models\ReminderTask;
use App\Models\User;
use App\Support\ExtraColumns\ExtraColumnInput;
use App\Support\Links\SourceLinkValidator;
use App\Support\Recurrence\RecurrenceRuleValidator;
use App\Support\Reminders\ReminderAuthority;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantMemberRule;
use App\Support\Timeline\ReminderTimelineWriter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

class CreateReminderTaskAction
{
    public function __construct(
        private readonly ReminderTimelineWriter $timelineWriter,
        private readonly ReminderAuthority $reminderAuthority,
        private readonly SourceLinkValidator $sourceLinkValidator,
        private readonly RecurrenceRuleValidator $recurrenceRuleValidator,
        private readonly ExtraColumnInput $extraColumns,
        private readonly TenantMemberRule $tenantMembers,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws Throwable
     */
    public function execute(array $input): ReminderTask
    {
        $tenantId = TenantContext::currentId(Auth::user()?->tenant_id);
        $table = (new ReminderTask)->getTable();

        $validated = Validator::make(
            $input,
            [
                'subject' => ['required', 'string', 'max:255'],
                'due_at' => ['nullable', 'date'],
                'note' => ['nullable', 'string'],
                'reminder_type_id' => ['nullable', 'string', Rule::exists('reminder_types', 'id')->where('tenant_id', $tenantId)],
                'assignee_id' => ['nullable', 'string', 'ulid', $this->tenantMembers->of((string) $tenantId)],
                'record_id' => ['nullable', 'string', Rule::exists('custom_records', 'id')->where('tenant_id', $tenantId)],
                ...$this->sourceLinkValidator->rules(),
                ...$this->recurrenceRuleValidator->rules(),
                ...$this->extraColumns->rules($table),
            ],
            [],
            $this->extraColumns->attributes($table),
        )->validate();

        $extraValues = $this->extraColumns->values($table, $validated);

        $recurrence = $this->recurrenceRuleValidator->attributes(
            $validated,
            isset($validated['due_at']) ? Carbon::parse($validated['due_at']) : null,
        );

        $actingUser = Auth::user();
        $actingUser = $actingUser instanceof User ? $actingUser : null;

        $this->reminderAuthority->assertMayLinkRecord($actingUser, $validated['record_id'] ?? null);
        $this->sourceLinkValidator->assertAccessible($actingUser, $validated);

        $userId = (string) Auth::id();

        return DB::transaction(function () use ($validated, $recurrence, $extraValues, $userId): ReminderTask {
            $reminder = ReminderTask::query()->create([
                'creator_id' => $userId,
                'owner_id' => $userId,
                'assignee_id' => $validated['assignee_id'] ?? $userId,
                'record_id' => $validated['record_id'] ?? null,
                'reminder_type_id' => $validated['reminder_type_id'] ?? null,
                'source_type' => $validated['source_type'] ?? null,
                'source_id' => $validated['source_id'] ?? null,
                'due_at' => $validated['due_at'] ?? null,
                'subject' => $validated['subject'],
                'note' => $validated['note'] ?? null,
                ...$recurrence,
                'recurrence_anchor_at' => $recurrence['recurrence_frequency'] === null ? null : ($validated['due_at'] ?? null),
                ...$extraValues,
            ]);

            $this->timelineWriter->record($reminder, ReminderEventState::Created, $reminder->created_at);

            return $reminder;
        });
    }
}
