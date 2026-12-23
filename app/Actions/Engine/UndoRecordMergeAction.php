<?php

declare(strict_types=1);

namespace App\Actions\Engine;

use App\DTOs\Engine\MergeUndoReport;
use App\Enums\Engine\MergeTransferCategory;
use App\Enums\Engine\MergeUndoRefusalReason;
use App\Exceptions\Engine\MergeUndoRefusedException;
use App\Models\CustomRecord;
use App\Models\RecordLink;
use App\Models\RecordMerge;
use App\Support\CustomFields\RecordDataCodec;
use App\Support\Engine\AuditRecorder;
use App\Support\Engine\MergeTransferCategories;
use App\Support\Engine\MergeTransferCounter;
use App\Support\Engine\ObjectTypeRegistry;
use App\Support\Engine\RecordValidator;
use App\Support\Engine\RollupOwnerStarter;
use App\Support\Timeline\TimelineRecorder;
use App\Traits\Engine\TranslatesUniqueViolations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class UndoRecordMergeAction
{
    use TranslatesUniqueViolations;

    public function __construct(
        private readonly MergeTransferCounter $counter,
        private readonly TimelineRecorder $timeline,
        private readonly RollupOwnerStarter $rollupStarter,
        private readonly UpdateRecordAction $updateRecord,
        private readonly RecordValidator $recordValidator,
        private readonly ObjectTypeRegistry $objectTypes,
        private readonly AuditRecorder $auditRecorder,
        private readonly MergeTransferCategories $transferCategories,
        private readonly RecordDataCodec $dataCodec,
    ) {}

    /**
     * @throws MergeUndoRefusedException
     * @throws Throwable
     */
    public function execute(RecordMerge $merge): MergeUndoReport
    {
        $this->guardUndoable($merge);

        return DB::transaction(function () use ($merge): MergeUndoReport {
            $merge = RecordMerge::query()
                ->withoutGlobalScopes()
                ->whereKey($merge->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->guardUndoable($merge);

            [$target, $source] = $this->lockPair($merge);

            $this->restoreSource($source);

            [$restoredFields, $keptFields] = $this->restoreFields($merge, $target);
            [$restoredTransfers, $unrecoverable] = $this->restoreTransfers($merge, $source);

            $merge->forceFill(['undone_at' => now()])->save();

            $this->recordTimeline($target, $source, $merge);

            return new MergeUndoReport(
                (string) $merge->getKey(),
                (string) $target->getKey(),
                (string) $source->getKey(),
                $restoredFields,
                $keptFields,
                $restoredTransfers,
                $unrecoverable,
            );
        });
    }

    /**
     * @throws MergeUndoRefusedException
     */
    private function guardUndoable(RecordMerge $merge): void
    {
        if ($merge->undone_at !== null) {
            throw new MergeUndoRefusedException(MergeUndoRefusalReason::AlreadyUndone);
        }

        $windowDays = (int) config('engine.merge.undo_window_days');
        $mergedAt = $merge->created_at;

        if ($windowDays > 0 && $mergedAt !== null && $mergedAt->copy()->addDays($windowDays)->isPast()) {
            throw new MergeUndoRefusedException(MergeUndoRefusalReason::WindowExpired);
        }
    }

    /**
     * @return array{0: CustomRecord, 1: CustomRecord}
     *
     * @throws MergeUndoRefusedException
     */
    private function lockPair(RecordMerge $merge): array
    {
        $targetId = (string) $merge->target_record_id;
        $sourceId = (string) $merge->source_record_id;

        $records = CustomRecord::query()
            ->withoutGlobalScopes()
            ->whereKey([$targetId, $sourceId])
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy(static fn (CustomRecord $record): string => (string) $record->getKey());

        $target = $records->get($targetId);

        if (!$target instanceof CustomRecord) {
            throw new MergeUndoRefusedException(MergeUndoRefusalReason::TargetGone);
        }

        return [
            $target,
            $records->get($sourceId) ?? throw (new ModelNotFoundException)->setModel(CustomRecord::class, [$sourceId]),
        ];
    }

    /**
     * @throws MergeUndoRefusedException
     * @throws Throwable
     */
    private function restoreSource(CustomRecord $source): void
    {
        $old = [
            'deleted_at' => $source->deleted_at?->toIso8601String(),
            'merged_into_record_id' => $source->merged_into_record_id,
        ];

        $this->assertUniqueValuesAreFree($source);

        $source->forceFill([
            'merged_into_record_id' => null,
            'merged_at' => null,
            'deleted_at' => null,
        ]);

        try {
            $source->save();
        } catch (QueryException $exception) {
            if ($this->isUniqueViolation($exception)) {
                throw new MergeUndoRefusedException(MergeUndoRefusalReason::IdentifierTaken);
            }

            throw $exception;
        }

        $this->auditRecorder->record(
            $source,
            $old,
            ['deleted_at' => null, 'merged_into_record_id' => null],
            $source->version,
        );
    }

    /**
     * @throws MergeUndoRefusedException
     */
    private function assertUniqueValuesAreFree(CustomRecord $source): void
    {
        try {
            $this->recordValidator->assertUniqueUnderLock(
                $this->objectTypes->forRecord($source),
                $source->data,
                $source->tenant_id,
                $source,
            );
        } catch (ValidationException) {
            throw new MergeUndoRefusedException(MergeUndoRefusalReason::IdentifierTaken);
        }
    }

    /**
     * @return array{0: list<string>, 1: list<string>}
     *
     * @throws Throwable
     */
    private function restoreFields(RecordMerge $merge, CustomRecord $target): array
    {
        $fields = $merge->resolution['fields'] ?? [];

        if (!is_array($fields) || $fields === []) {
            return [[], []];
        }

        $definitions = $this->objectTypes->fields($target->object_type_id);
        $data = $this->dataCodec->decode($definitions, $target->data ?? []);
        $entries = array_filter($fields, static fn (mixed $entry): bool => is_array($entry) && array_key_exists('after', $entry));
        $afterValues = $this->dataCodec->decode($definitions, array_map(static fn (array $entry): mixed => $entry['after'], $entries));
        $beforeValues = $this->dataCodec->decode($definitions, array_map(static fn (array $entry): mixed => $entry['before'] ?? null, $entries));
        $restoredValues = [];
        $kept = [];

        foreach (array_keys($entries) as $key) {
            $key = (string) $key;
            $after = $afterValues[$key];
            $before = $beforeValues[$key];

            if ($after === $before) {
                continue;
            }

            if (($data[$key] ?? null) !== $after) {
                $kept[] = $key;

                continue;
            }

            $restoredValues[$key] = $before;
        }

        if ($restoredValues !== []) {
            $this->updateRecord->execute($target, [
                'version' => $target->version,
                'data' => $restoredValues,
            ]);
        }

        return [array_map(strval(...), array_keys($restoredValues)), $kept];
    }

    /**
     * @return array{0: array<string, int>, 1: array<string, int>}
     */
    private function restoreTransfers(RecordMerge $merge, CustomRecord $source): array
    {
        $transfers = $merge->transfers;
        $restored = [];
        $unrecoverable = [];

        foreach ($this->transferCategories->keys() as $category) {
            $entry = $transfers[$category] ?? null;

            if (!is_array($entry)) {
                continue;
            }

            $moved = is_array($entry['moved'] ?? null) ? $entry['moved'] : [];
            $folded = is_array($entry['folded'] ?? null) ? $entry['folded'] : [];
            $discarded = is_array($entry['discarded'] ?? null) ? $entry['discarded'] : [];

            $count = $this->rewind($category, $moved, $source);

            if ($count > 0) {
                $restored[$category] = $count;
            }

            $lost = count($folded) + count($discarded);

            if ($lost > 0) {
                $unrecoverable[$category] = $lost;
            }
        }

        return [$restored, $unrecoverable];
    }

    /**
     * @param  array<int, mixed>  $moved
     */
    private function rewind(string $category, array $moved, CustomRecord $source): int
    {
        $count = 0;

        foreach ($moved as $entry) {
            if (!is_array($entry) || !is_string($entry['id'] ?? null) || !is_array($entry['before'] ?? null)) {
                continue;
            }

            /** @var array<string, mixed> $before */
            $before = $entry['before'];

            if ($category === MergeTransferCategory::Links->value) {
                $count += $this->rewindLink($entry['id'], $before, $source);

                continue;
            }

            $query = $this->counter->query($category, (string) $source->getKey());

            if (!$query instanceof Builder) {
                continue;
            }

            $count += $query->getModel()->newQuery()
                ->withoutGlobalScopes()
                ->whereKey($entry['id'])
                ->update($before);
        }

        return $count;
    }

    /**
     * @param  array<string, mixed>  $before
     */
    private function rewindLink(string $linkId, array $before, CustomRecord $source): int
    {
        $link = RecordLink::query()
            ->withoutGlobalScopes()
            ->whereKey($linkId)
            ->first();

        if (!$link instanceof RecordLink) {
            return 0;
        }

        $rewound = RecordLink::query()
            ->withoutGlobalScopes()
            ->whereKey($linkId)
            ->update($before);

        $this->rollupStarter->startForRecordIds((string) $source->getAttribute('tenant_id'), [
            (string) $link->getAttribute('from_record_id'),
            (string) ($before['from_record_id'] ?? ''),
        ]);

        return $rewound;
    }

    private function recordTimeline(CustomRecord $target, CustomRecord $source, RecordMerge $merge): void
    {
        $mergeId = (string) $merge->getKey();

        foreach ([$target, $source] as $record) {
            $this->timeline->record($record, 'merge', [[
                'source_id' => $mergeId,
                'payload' => ['direction' => 'undone'],
            ]]);
        }
    }
}
