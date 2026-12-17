<?php

declare(strict_types=1);

use App\Actions\Engine\DeletePurgedFilesAction;
use App\Actions\Engine\PurgeRecordAction;
use App\Contracts\Outbox\OutboxWriter;
use App\DTOs\Outbox\OutboxSubject;
use App\Exceptions\Engine\PurgedFilesNotDeletedException;
use App\Models\CustomRecord;
use App\Support\Modules\RecordExtensions;
use App\Support\Storage\AttachmentStorage;
use Illuminate\Support\Facades\Log;
use Tests\Support\Doubles\StaticQueryConnection;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

afterEach(function (): void {
    StaticQueryConnection::uninstall();
    Mockery::close();
});

it('hands the attachment files of a purged record to the outbox before the row that references them is gone', function (): void {
    $tenantId = ModelStub::ulid('tenant');
    $recordId = ModelStub::ulid('purged-record');
    $file = ['disk' => 'private', 'path' => "attachments/{$tenantId}/{$recordId}/contract.pdf"];
    $deletedBeforeRead = null;

    $connection = StaticQueryConnection::install(function (string $sql) use (&$connection, &$deletedBeforeRead, $file): array {
        if (!str_contains($sql, 'from "attachments"')) {
            return [];
        }

        $deletedBeforeRead = $connection->writtenSqlOf('custom_records');

        return [$file];
    }, static fn (): int => 1);

    $outbox = Mockery::mock(OutboxWriter::class);
    $outbox->shouldReceive('record')
        ->once()
        ->with('record.purged', $tenantId, Mockery::on(static fn (OutboxSubject $subject): bool => $subject->id === $recordId), ['files' => [$file]]);

    $extensions = Mockery::mock(RecordExtensions::class);
    $extensions->shouldReceive('deleting')->once();

    $record = ModelStub::make(CustomRecord::class, ['id' => $recordId, 'tenant_id' => $tenantId, 'object_type_id' => ModelStub::ulid('companies'), 'deleted_at' => '2026-01-01 00:00:00']);

    (new PurgeRecordAction($extensions, $outbox))->execute($record);

    $read = array_values(array_filter($connection->queries, static fn (array $query): bool => str_contains($query['sql'], 'from "attachments"')));

    expect($deletedBeforeRead)->toBe([])
        ->and($connection->writtenSqlOf('custom_records'))->not->toBe([])
        ->and($read)->toHaveCount(1)
        ->and($read[0]['sql'])->toContain('"tenant_id" = ?', '"record_id" = ?')
        ->and($read[0]['sql'])->not->toContain('deleted_at')
        ->and($read[0]['bindings'])->toBe([$tenantId, $recordId]);
});

it('deletes the remaining files of a purged record and asks for a retry when one storage refuses', function (): void {
    Log::spy();

    $storage = Mockery::mock(AttachmentStorage::class);
    $storage->shouldReceive('delete')->once()->with('gone', 'scan.pdf')->andThrow(new InvalidArgumentException('Disk [gone] does not have a configured driver.'));
    $storage->shouldReceive('delete')->once()->with('private', 'contract.pdf')->andReturn(true);

    $delete = fn (): int => (new DeletePurgedFilesAction($storage))->execute(
        [['disk' => 'gone', 'path' => 'scan.pdf'], ['disk' => 'private', 'path' => 'contract.pdf']],
        ['record_id' => ModelStub::ulid('purged-record')],
    );

    expect($delete)->toThrow(PurgedFilesNotDeletedException::class);
});
