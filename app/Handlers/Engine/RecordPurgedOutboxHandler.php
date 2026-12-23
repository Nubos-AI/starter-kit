<?php

declare(strict_types=1);

namespace App\Handlers\Engine;

use App\Contracts\Engine\PurgeRecordFilesWorkflowInterface;
use App\Contracts\Outbox\IdempotentOutboxHandler;
use App\Contracts\Temporal\ProcessStarterInterface;
use App\DTOs\Engine\RecordPurgeData;
use App\DTOs\Outbox\OutboxMessage;
use App\DTOs\Temporal\ProcessStartData;
use App\Enums\Outbox\OutboxTopic;
use App\Support\Temporal\ProcessId;
use Temporal\Common\IdReusePolicy;

class RecordPurgedOutboxHandler implements IdempotentOutboxHandler
{
    public function __construct(private readonly ProcessStarterInterface $processes) {}

    public function topic(): string
    {
        return OutboxTopic::RecordPurged->value;
    }

    public function handle(OutboxMessage $message): void
    {
        $input = RecordPurgeData::fromTemporalPayload([
            'tenant_id' => $message->tenantId,
            'record_id' => $message->subject->id,
            'files' => $message->payload['files'] ?? [],
        ]);

        $this->processes->start(new ProcessStartData(
            workflow: PurgeRecordFilesWorkflowInterface::class,
            workflowId: ProcessId::forTenant('record-purge', $input->tenantId, $input->recordId),
            arguments: [$input],
            reusePolicy: IdReusePolicy::AllowDuplicateFailedOnly,
        ));
    }
}
