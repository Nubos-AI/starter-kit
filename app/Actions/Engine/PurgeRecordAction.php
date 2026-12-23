<?php

declare(strict_types=1);

namespace App\Actions\Engine;

use App\Contracts\Outbox\OutboxWriter;
use App\DTOs\Outbox\OutboxSubject;
use App\Enums\Outbox\OutboxTopic;
use App\Models\CustomRecord;
use App\Support\Modules\RecordExtensions;
use App\Support\Storage\StoredFiles;
use Illuminate\Support\Facades\DB;
use Throwable;

class PurgeRecordAction
{
    public function __construct(
        private readonly RecordExtensions $extensions,
        private readonly OutboxWriter $outbox,
    ) {}

    /**
     * @throws Throwable
     */
    public function execute(CustomRecord $record): void
    {
        DB::transaction(function () use ($record): void {
            $this->extensions->deleting($record);

            $files = StoredFiles::of(
                DB::table('attachments')->where('tenant_id', $record->tenant_id)->where('record_id', $record->getKey()),
            );

            $record->forceDelete();

            if ($files !== []) {
                $this->outbox->record(OutboxTopic::RecordPurged->value, $record->tenant_id, OutboxSubject::of($record), ['files' => $files]);
            }
        });
    }
}
