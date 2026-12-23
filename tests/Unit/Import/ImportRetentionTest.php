<?php

declare(strict_types=1);

use App\Actions\Import\FinalizeImportAction;
use App\Actions\Import\PurgeExpiredImportsAction;
use App\Models\ImportJob;
use App\Support\Export\ExportCellSanitizer;
use App\Support\Import\ImportReaderFactory;
use App\Support\Import\ImportRetention;
use App\Support\Import\PreparedImportRows;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Tests\Support\Doubles\StaticQueryConnection;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    Log::spy();

    $this->tenantId = ModelStub::ulid('tenant');
    $this->userId = ModelStub::ulid('importer');
    $this->jobId = ModelStub::ulid('import-run');
    $this->source = "imports/{$this->tenantId}/{$this->userId}/running.csv";

    $this->disk = Mockery::mock(Filesystem::class);
    $this->filesystems = Mockery::mock(Factory::class);
    $this->filesystems->shouldReceive('disk')->with('uploads')->andReturn($this->disk);

    $this->job = [
        'id' => $this->jobId,
        'tenant_id' => $this->tenantId,
        'user_id' => $this->userId,
        'status' => 'running',
        'source_disk' => 'uploads',
        'source_path' => $this->source,
        'total_rows' => 1,
        'processed_rows' => 1,
    ];
});

afterEach(function (): void {
    StaticQueryConnection::uninstall();
    Mockery::close();
});

it('deletes expired uploads and error reports, unlinks the report and keeps the files of a running import', function (): void {
    $abandoned = "imports/{$this->tenantId}/{$this->userId}/abandoned.xlsx";
    $report = "imports/{$this->tenantId}/errors/".ModelStub::ulid('finished-run').'.csv';
    $recent = "imports/{$this->tenantId}/{$this->userId}/recent.csv";
    $prepared = "imports/{$this->tenantId}/{$this->userId}/prepared/{$this->jobId}/manifest.json";
    $expiredAt = CarbonImmutable::now()->subDays(8)->getTimestamp();

    $this->disk->shouldReceive('allFiles')->with("imports/{$this->tenantId}")->andReturn([$abandoned, $report, $recent, $this->source, $prepared]);
    $this->disk->shouldReceive('lastModified')->andReturnUsing(static fn (string $path): int => $path === $recent ? CarbonImmutable::now()->getTimestamp() : $expiredAt);

    $deleted = [];
    $this->disk->shouldReceive('delete')->andReturnUsing(function (string $path) use (&$deleted): bool {
        $deleted[] = $path;

        return true;
    });

    $config = Mockery::mock(Repository::class);
    $config->shouldReceive('get')->with('engine.import.retention_days')->andReturn(7);
    $config->shouldReceive('get')->with('engine.import.purge_chunk_size')->andReturn(200);

    $readers = Mockery::mock(ImportReaderFactory::class);
    $readers->shouldReceive('uploadDisk')->andReturn('uploads');

    $connection = StaticQueryConnection::install(fn (): array => [$this->job], static fn (): int => 1);

    $purge = new PurgeExpiredImportsAction($config, $this->filesystems, $readers, new PreparedImportRows, new ImportRetention($config, $this->filesystems, $readers));

    expect($purge->execute($this->tenantId))->toBe(2)
        ->and($deleted)->toBe([$abandoned, $report])
        ->and($connection->queries[0]['sql'])->toContain('"tenant_id" = ?', '"status" in (?, ?)')
        ->and($connection->queries[0]['bindings'])->toContain($this->tenantId, 'pending', 'running')
        ->and($connection->writtenStatements)->toHaveCount(1)
        ->and($connection->writtenStatements[0]['sql'])->toContain('update "import_jobs" set "error_report_path" = ?', '"tenant_id" = ?')
        ->and($connection->writtenStatements[0]['bindings'])->toContain($this->tenantId, $report);
});

it('deletes the uploaded source once its last import has ended', function (bool $isUsedByAnotherRun): void {
    Cache::shouldReceive('get')->andReturn([]);

    StaticQueryConnection::install(
        fn (string $sql): array => str_contains($sql, 'exists') ? [['exists' => $isUsedByAnotherRun]] : [$this->job],
        static fn (): int => 1,
    );

    $prepared = Mockery::mock(PreparedImportRows::class);
    $prepared->shouldReceive('delete')->once()->with(Mockery::type(ImportJob::class));

    $this->disk->shouldReceive('delete')->times($isUsedByAnotherRun ? 0 : 1)->with($this->source)->andReturn(true);

    expect((new FinalizeImportAction($prepared, $this->filesystems, new ExportCellSanitizer))->execute($this->tenantId, $this->jobId))->toBeTrue();
})->with(['no other run' => false, 'another unfinished run' => true]);
