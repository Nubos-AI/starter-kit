<?php

declare(strict_types=1);

namespace App\Http\Controllers\Notifications;

use App\Actions\Notifications\DeleteNotificationRuleAction;
use App\Actions\Notifications\SaveNotificationRuleAction;
use App\Enums\Engine\ObjectTypeCapability;
use App\Enums\ExtraColumns\ExtraColumnSurface;
use App\Http\Controllers\Abstracts\Controller;
use App\Models\NotificationRule;
use App\Models\ObjectType;
use App\Support\Engine\ObjectTypeCapabilityGuard;
use App\Support\Notifications\RuleMatcher;
use App\Support\Notifications\RuleSegmentGuard;
use App\Traits\Http\RespondsWithValidationErrors;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class NotificationRulesController extends Controller
{
    use RespondsWithValidationErrors;

    private int $previewCap = 10_000;

    public function __construct(
        private readonly SaveNotificationRuleAction $saveNotificationRuleAction,
        private readonly DeleteNotificationRuleAction $deleteNotificationRuleAction,
        private readonly RuleMatcher $ruleMatcher,
        private readonly ObjectTypeCapabilityGuard $capabilities,
        private readonly RuleSegmentGuard $segmentGuard,
    ) {}

    public function index(Request $request, ObjectType $objectType): JsonResponse
    {
        $this->authorize('manage', [NotificationRule::class, $objectType]);

        $this->assertSupportsRecords($objectType);

        $rules = NotificationRule::query()
            ->where('object_type_id', $objectType->getKey())
            ->orderByDesc('created_at')
            ->get();

        return new JsonResponse(['data' => $rules->map(fn (NotificationRule $rule): array => $this->present($rule))->all()]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('manage', [NotificationRule::class, $type = $this->resolveObjectType((string) $request->input('object_type_id'))]);

        $this->assertSupportsRecords($type);

        $user = $this->actingUser($request);

        try {
            $rule = $this->saveNotificationRuleAction->create($request->all(), $user);
        } catch (ValidationException $exception) {
            return $this->validationResponse($exception);
        }

        return new JsonResponse(['data' => $this->present($rule)], Response::HTTP_CREATED);
    }

    public function update(Request $request, NotificationRule $rule): JsonResponse
    {
        $this->authorize('manage', [NotificationRule::class, $rule->objectType]);

        $this->assertSupportsRecords($rule->objectType);

        $user = $this->actingUser($request);

        try {
            $updated = $this->saveNotificationRuleAction->update($rule, $request->all(), $user);
        } catch (ValidationException $exception) {
            return $this->validationResponse($exception);
        }

        return new JsonResponse(['data' => $this->present($updated)]);
    }

    public function destroy(Request $request, NotificationRule $rule): JsonResponse
    {
        $this->authorize('manage', [NotificationRule::class, $rule->objectType]);

        $this->assertSupportsRecords($rule->objectType);

        $this->deleteNotificationRuleAction->execute($rule);

        return new JsonResponse(status: Response::HTTP_NO_CONTENT);
    }

    public function preview(Request $request): JsonResponse
    {
        $this->authorize('manage', [NotificationRule::class, $type = $this->resolveObjectType((string) $request->input('object_type_id'))]);

        $this->assertSupportsRecords($type);

        $user = $this->actingUser($request);

        $validated = $request->validate([
            'object_type_id' => ['required', 'string'],
            'segment_id' => ['nullable', 'string'],
            'filter_definition' => ['nullable', 'array'],
        ]);

        $this->segmentGuard->assertVisible($user, $validated['segment_id'] ?? null);

        $rule = new NotificationRule;
        $rule->object_type_id = $type->getKey();
        $rule->segment_id = $validated['segment_id'] ?? null;
        $rule->filter_definition = $validated['filter_definition'] ?? null;

        $count = $this->ruleMatcher->scopeQuery($rule, $user)->count();

        return new JsonResponse([
            'count' => $count,
            'approximate' => $count >= $this->previewCap,
        ]);
    }

    private function assertSupportsRecords(?ObjectType $objectType): void
    {
        if ($objectType instanceof ObjectType) {
            $this->capabilities->assertSupports($objectType, ObjectTypeCapability::Records);
        }
    }

    protected function resolveObjectType(string $id): ObjectType
    {
        return ObjectType::query()->whereKey($id)->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(NotificationRule $rule): array
    {
        return [
            'id' => $rule->getKey(),
            'objectTypeId' => $rule->object_type_id,
            'name' => $rule->name,
            'triggerType' => $rule->trigger_type,
            'config' => $rule->config,
            'segmentId' => $rule->segment_id,
            'filterDefinition' => $rule->filter_definition,
            'action' => $rule->action,
            'isActive' => $rule->is_active,
            'extraColumns' => $rule->extraColumnValues(ExtraColumnSurface::Form, ExtraColumnSurface::Detail, ExtraColumnSurface::List),
        ];
    }
}
