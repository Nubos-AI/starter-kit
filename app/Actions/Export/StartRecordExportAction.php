<?php

declare(strict_types=1);

namespace App\Actions\Export;

use App\Enums\Export\ExportFormat;
use App\Enums\Export\ExportJobStatus;
use App\Models\ExportJob;
use App\Models\ObjectType;
use App\Models\User;
use App\Support\Reports\ReportDrillDownInput;
use App\Support\Validation\MaxEncodedSizeRule;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class StartRecordExportAction
{
    /**
     * @var list<string>
     */
    private array $scopeKeys = ['mode', 'segmentId', 'filterModel', 'search', 'sortModel', 'drillDown'];

    private int $maxScopeBytes = 65536;

    private int $maxFields = 500;

    public function __construct(
        private readonly ReportDrillDownInput $drillDownInput,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function execute(ObjectType $objectType, User $user, array $input): ExportJob
    {
        $validated = Validator::make(
            $input,
            [
                'format' => ['required', 'string', Rule::enum(ExportFormat::class)],
                'scope' => ['required', 'array', new MaxEncodedSizeRule($this->maxScopeBytes)],
                'scope.mode' => ['required', 'string', 'in:view,segment,whole-type'],
                'scope.segmentId' => ['nullable', 'string', 'max:255'],
                'scope.filterModel' => ['nullable', 'array'],
                'scope.search' => ['nullable', 'string', 'max:255'],
                'scope.sortModel' => ['nullable', 'array'],
                'scope.drillDown' => ['nullable', 'array'],
                ...$this->drillDownInput->rules('scope.drillDown.'),
                'fields' => ['nullable', 'array', "max:{$this->maxFields}"],
                'fields.*' => ['string', 'max:255'],
            ]
        )->validate();

        /** @var array<string, mixed> $scope */
        $scope = Arr::only($validated['scope'], $this->scopeKeys);

        if ($scope['mode'] === 'view') {
            $this->drillDownInput->parse(
                is_array($scope['drillDown'] ?? null) ? $scope['drillDown'] : [],
                is_string($scope['segmentId'] ?? null) && $scope['segmentId'] !== '' ? $scope['segmentId'] : null,
                'scope.drillDown.',
            );
        }

        /** @var list<string> $fields */
        $fields = array_values(array_filter(
            is_array($validated['fields'] ?? null) ? $validated['fields'] : [],
            static fn (mixed $key): bool => is_string($key),
        ));

        return ExportJob::query()->create([
            'tenant_id' => (string) $user->tenant_id,
            'object_type_id' => $objectType->getKey(),
            'user_id' => (string) $user->getKey(),
            'status' => ExportJobStatus::Running,
            'format' => ExportFormat::from((string) $validated['format']),
            'scope' => $scope,
            'fields' => $fields,
            'started_at' => now(),
        ]);
    }
}
