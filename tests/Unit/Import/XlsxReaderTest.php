<?php

declare(strict_types=1);

use App\Support\Import\FileFormatDetector;
use App\Support\Import\ImportReaderFactory;
use App\Support\Import\XlsxReader;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

afterEach(function (): void {
    Mockery::close();
});

it('creates no cells for a sparse sheet whose last value lies far beyond the header', function (): void {
    $worksheet = (new Spreadsheet)->getActiveSheet();
    $worksheet->setCellValue('A1', 'Name');
    $worksheet->setCellValue('A2', 'Ada');
    $worksheet->setCellValue('XFD2', 'x');
    $worksheet->setCellValue('A4', 'Grace');

    $reflection = new ReflectionClass(XlsxReader::class);
    $reader = $reflection->newInstanceWithoutConstructor();
    $reflection->getProperty('worksheet')->setValue($reader, $worksheet);

    $rows = iterator_to_array($reader->rows(), false);

    expect($rows)->toBe([['Name' => 'Ada'], ['Name' => 'Grace']])
        ->and($worksheet->getCellCollection()->getCoordinates())->toHaveCount(4);
});

it('refuses a header with more columns than configured', function (): void {
    $config = Mockery::mock(Repository::class);
    $config->shouldReceive('get')->with('engine.import.max_columns')->andReturn(2);

    $factory = new ImportReaderFactory(Mockery::mock(FileFormatDetector::class), $config);
    $factory->assertHeaderWithinLimit(['a', 'b']);

    expect(static fn () => $factory->assertHeaderWithinLimit(['a', 'b', 'c']))->toThrow(ValidationException::class);
});
