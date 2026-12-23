<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Enums\Notifications\RuleActionType;
use App\Exceptions\Engine\InvalidFilterTreeException;
use App\Models\NotificationRule;
use App\Models\User;
use App\Support\ExtraColumns\ExtraColumnInput;
use App\Support\Notifications\RuleMatcher;
use App\Support\Notifications\RuleSegmentGuard;
use App\Support\Notifications\RuleTriggerFieldGuard;
use App\Support\Tenancy\TenantContext;
use App\Support\Validation\MaxEncodedSizeRule;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SaveNotificationRuleAction
{
    private string $fieldKeyPattern = '/^[a-z][a-z0-9_]*$/D';

    /**
     * @var list<string>
     */
    private array $leadStageUnits = ['hour', 'day', 'week', 'month'];

    private int $maxLeadStages = 20;

    private int $maxWatchedFields = 100;

    private int $maxOffset = 3650;

    private int $maxConfigBytes = 16384;

    private int $maxFilterBytes = 65536;

    private int $maxActionBytes = 4096;

    public function __construct(
        private readonly RuleSegmentGuard $segmentGuard,
        private readonly RuleMatcher $ruleMatcher,
        private readonly RuleTriggerFieldGuard $triggerFieldGuard,
        private readonly ExtraColumnInput $extraColumns,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function create(array $input, User $creator): NotificationRule
    {
        $validated = Validator::make($input, [...$this->rules($creator), ...$this->extraColumns->rules($this->table())], [], $this->extraColumns->attributes($this->table()))->validate();

        $this->segmentGuard->assertVisible($creator, $validated['segment_id'] ?? null);
        $this->assertFilterReadable($validated['object_type_id'], $validated['filter_definition'] ?? null, $creator);
        $this->triggerFieldGuard->assertReadable($creator, $validated['object_type_id'], $validated['config'] ?? null);

        return NotificationRule::query()->create([
            'object_type_id' => $validated['object_type_id'],
            'name' => $validated['name'],
            'trigger_type' => $validated['trigger_type'],
            'config' => $validated['config'] ?? null,
            'segment_id' => $validated['segment_id'] ?? null,
            'filter_definition' => $validated['filter_definition'] ?? null,
            'action' => $validated['action'] ?? [RuleActionType::Notify->value => true, RuleActionType::CreateReminder->value => null],
            'is_active' => $validated['is_active'] ?? true,
            'created_by_id' => $creator->getKey(),
            ...$this->extraColumns->values($this->table(), $validated),
        ]);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function update(NotificationRule $rule, array $input, User $editor): NotificationRule
    {
        $validated = Validator::make($input, [...$this->rules($editor, false), ...$this->extraColumns->rules($this->table())], [], $this->extraColumns->attributes($this->table()))->validate();

        $this->segmentGuard->assertVisible($editor, $validated['segment_id'] ?? null);
        $this->assertFilterReadable($rule->object_type_id, $validated['filter_definition'] ?? null, $editor);
        $this->triggerFieldGuard->assertReadable($editor, $rule->object_type_id, $validated['config'] ?? null);

        $rule->fill([
            ...Arr::only($validated, ['name', 'trigger_type', 'config', 'segment_id', 'filter_definition', 'action', 'is_active']),
            ...$this->extraColumns->values($this->table(), $validated),
        ]);

        $rule->save();

        return $rule;
    }

    private function table(): string
    {
        return (new NotificationRule)->getTable();
    }

    /**
     * @throws AuthorizationException
     * @throws InvalidFilterTreeException
     */
    private function assertFilterReadable(string $objectTypeId, mixed $filterDefinition, User $user): void
    {
        if (!is_array($filterDefinition) || $filterDefinition === []) {
            return;
        }

        $probe = new NotificationRule;
        $probe->object_type_id = $objectTypeId;
        $probe->filter_definition = $filterDefinition;

        $this->ruleMatcher->scopeQuery($probe, $user);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(User $user, bool $isCreate = true): array
    {
        $tenantId = TenantContext::currentId((string) $user->tenant_id);
        $required = $isCreate ? 'required' : 'sometimes';

        return [
            'object_type_id' => [$isCreate ? 'required' : 'prohibited', 'string', Rule::exists('object_types', 'id')->where('tenant_id', $tenantId)],
            'name' => [$required, 'string', 'max:255'],
            'trigger_type' => [$required, Rule::in(['date_based', 'assignment', 'field_change', 'creation', ...array_keys(config('modules.notifications.trigger_fields', []))])],
            'config' => ['nullable', 'array', new MaxEncodedSizeRule($this->maxConfigBytes)],
            'config.date_field_key' => ['nullable', 'string', 'max:255', "regex:{$this->fieldKeyPattern}"],
            'config.lead_stages' => ['nullable', 'array', "max:{$this->maxLeadStages}"],
            'config.lead_stages.*' => ['array'],
            'config.lead_stages.*.value' => ['required', 'integer', 'min:0', "max:{$this->maxOffset}"],
            'config.lead_stages.*.unit' => ['sometimes', 'string', Rule::in($this->leadStageUnits)],
            'config.watched_field_keys' => ['nullable', 'array', "max:{$this->maxWatchedFields}"],
            'config.watched_field_keys.*' => ['string', 'max:255', "regex:{$this->fieldKeyPattern}"],
            'segment_id' => ['nullable', 'string', Rule::exists('segments', 'id')->where('tenant_id', $tenantId)],
            'filter_definition' => ['nullable', 'array', new MaxEncodedSizeRule($this->maxFilterBytes)],
            'action' => ['nullable', 'array', new MaxEncodedSizeRule($this->maxActionBytes)],
            'action.'.RuleActionType::Notify->value => ['sometimes', 'boolean'],
            'action.'.RuleActionType::CreateReminder->value => ['nullable', 'array'],
            'action.'.RuleActionType::CreateReminder->value.'.subject' => ['nullable', 'string', 'max:255'],
            'action.'.RuleActionType::CreateReminder->value.'.due_offset' => ['nullable', 'integer', 'min:0', "max:{$this->maxOffset}"],
            'is_active' => ['boolean'],
        ];
    }
}
