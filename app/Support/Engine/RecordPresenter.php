<?php

declare(strict_types=1);

namespace App\Support\Engine;

use App\Models\CustomRecord;
use App\Models\User;
use App\Support\Authorization\FieldVisibilityResolver;
use App\Support\CustomFields\RecordDataCodec;
use App\Support\Modules\RecordExtensions;
use JsonException;

class RecordPresenter
{
    public function __construct(
        private readonly RecordTitleResolver $titles,
        private readonly FieldVisibilityResolver $visibility,
        private readonly RecordExtensions $extensions,
        private readonly ObjectTypeRegistry $objectTypes,
        private readonly RecordDataCodec $dataCodec,
    ) {}

    /** @return array<string, mixed> */
    public function extensions(CustomRecord $record): array
    {
        return $this->extensions->resource($record);
    }

    public function title(CustomRecord $record, ?User $viewer): string
    {
        return $viewer === null
            ? (string) ($record->record_number ?? $record->getKey())
            : $this->titles->titleFor($viewer, $record);
    }

    /** @return list<string> */
    public function suppliedKeys(CustomRecord $record): array
    {
        return array_map(strval(...), array_keys($this->extensions->suppliedValues($record)));
    }

    /**
     * @return array<string, mixed>
     *
     * @throws JsonException
     */
    public function visibleData(CustomRecord $record, ?User $viewer): array
    {
        $data = [
            ...$this->dataCodec->decode($this->objectTypes->fields($record->object_type_id), $record->data ?? []),
            ...$this->extensions->suppliedValues($record),
        ];

        if ($viewer === null) {
            return $data;
        }

        $forbidden = $this->visibility->forbiddenReadFieldKeys($viewer, $record->object_type_id);

        return array_diff_key($data, array_flip($forbidden));
    }
}
