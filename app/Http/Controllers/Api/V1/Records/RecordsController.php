<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Records;

use App\Actions\Engine\CreateRecordAction;
use App\Actions\Engine\DeleteRecordAction;
use App\Actions\Engine\UpdateRecordAction;
use App\Exceptions\StaleRecordException;
use App\Http\Controllers\Abstracts\Controller;
use App\Http\Resources\Api\JsonApiRecordCollection;
use App\Http\Resources\Api\JsonApiRecordResource;
use App\Models\CustomRecord;
use App\Models\ObjectType;
use App\Support\Api\ApiQueryCompiler;
use App\Support\Engine\ObjectTypeRegistry;
use App\Support\Modules\ModuleAccess;
use App\Traits\Engine\RespondsWithRecords;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

#[Middleware('idempotency', only: ['store'])]
class RecordsController extends Controller
{
    use RespondsWithRecords;

    use AuthorizesRequests;

    public function __construct(
        private ObjectTypeRegistry $objectTypes,
        private ApiQueryCompiler $queryCompiler,
        private readonly CreateRecordAction $createRecordAction,
        private readonly UpdateRecordAction $updateRecordAction,
        private readonly DeleteRecordAction $deleteRecordAction,
        private readonly ?ModuleAccess $access = null,
    ) {}

    public function index(Request $request, string $typeSlug): JsonApiRecordCollection|JsonResponse
    {
        $this->authorizePermission($request, "{$this->objectType($typeSlug)->slug}.view");

        $type = $this->objectType($typeSlug);
        $actor = $this->actingUser($request);

        $rejection = $this->queryCompiler->reject($request, $type, $actor);

        if ($rejection !== null) {
            return $rejection;
        }

        $size = min(100, max(1, (int) $request->input('page.size', 25)));

        $cursor = $request->input('page.cursor');

        $query = CustomRecord::query()->ofType($type);

        $records = $this->queryCompiler->applyToQuery($query, $request, $type, $actor)
            ->cursorPaginate($size, ['*'], 'page[cursor]', is_string($cursor) ? $cursor : null);

        return new JsonApiRecordCollection($records);
    }

    public function show(Request $request, string $typeSlug, string $record): JsonApiRecordResource
    {
        $this->authorize('view', $model = $this->resolveRecordOfType($this->objectType($typeSlug), $record));

        return new JsonApiRecordResource($model);
    }

    public function store(Request $request, string $typeSlug): JsonResponse
    {
        $this->authorizePermission($request, "{$this->objectType($typeSlug)->slug}.create");

        $type = $this->objectType($typeSlug);

        $validated = $request->validate(array_merge($this->sharedAttributeRules(), $this->moduleAttributeRules()));

        $record = $this->createRecordAction->execute(array_merge(
            $this->actionInput($validated),
            ['object_type_id' => $type->getKey()],
        ), isUserInput: true);

        return JsonApiRecordResource::make($record)->response()->setStatusCode(201);
    }

    public function update(Request $request, string $typeSlug, string $record): JsonApiRecordResource
    {
        $this->authorize('update', $model = $this->resolveRecordOfType($this->objectType($typeSlug), $record));

        $validated = $request->validate(array_merge($this->sharedAttributeRules(), [
            'data.attributes.version' => ['required', 'integer'],
        ]));

        try {
            $updated = $this->updateRecordAction->execute($model, array_merge(
                $this->actionInput($validated),
                ['version' => $request->input('data.attributes.version')],
            ));
        } catch (StaleRecordException $exception) {
            throw $exception->withRecord($this->freshRecord($model));
        }

        return new JsonApiRecordResource($updated);
    }

    public function destroy(Request $request, string $typeSlug, string $record): Response
    {
        $this->authorize('delete', $model = $this->resolveRecordOfType($this->objectType($typeSlug), $record));

        $reason = $request->input('data.attributes.deletionReason');

        try {
            $this->deleteRecordAction->execute($model, $reason === null ? [] : ['deletion_reason' => $reason]);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(collect($exception->errors())
                ->mapWithKeys(static fn (array $messages, string $field): array => [$field === 'deletion_reason' ? 'deletionReason' : $field => $messages])
                ->all());
        }

        return response()->noContent();
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function sharedAttributeRules(): array
    {
        return [
            'data' => ['required', 'array'],
            'data.attributes' => ['required', 'array'],
            'data.attributes.data' => ['nullable', 'array'],
            'data.attributes.ownerId' => ['nullable', 'string'],
            'data.attributes.externalReferenceId' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    private function moduleAttributeRules(): array
    {
        $rules = [];

        foreach (array_keys(config('modules.records.api_aliases', [])) as $attribute) {
            $rules["data.attributes.{$attribute}"] = ['nullable', 'string'];
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function actionInput(array $validated): array
    {
        $envelope = $validated['data'] ?? null;
        $attributes = is_array($envelope) ? ($envelope['attributes'] ?? null) : null;
        $attributes = is_array($attributes) ? $attributes : [];

        $columns = [
            'data' => 'data',
            'ownerId' => 'owner_id',
            'externalReferenceId' => 'external_reference_id',
            ...config('modules.records.api_aliases', []),
        ];

        $input = [];

        foreach ($columns as $attribute => $column) {
            if (array_key_exists($attribute, $attributes)) {
                $input[$column] = $attributes[$attribute];
            }
        }

        return $input;
    }

    private function objectType(string $typeSlug): ObjectType
    {
        $type = $this->objectTypes->bySlug($typeSlug);

        if (!($this->access?->allowsObjectType($type) ?? true)) {
            throw (new ModelNotFoundException)->setModel(ObjectType::class, [$typeSlug]);
        }

        return $type;
    }

    private function resolveRecordOfType(ObjectType $type, string $identifier): CustomRecord
    {
        $query = CustomRecord::query()->ofType($type);

        $record = Str::isUlid($identifier)
            ? $query->whereKey($identifier)->first()
            : $query->where('record_number', $identifier)->first();

        if (!$record instanceof CustomRecord) {
            throw (new ModelNotFoundException)->setModel(CustomRecord::class, [$identifier]);
        }

        return $record;
    }
}
