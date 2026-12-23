<?php

declare(strict_types=1);

namespace App\Support\Import;

use Generator;
use PhpOffice\PhpSpreadsheet\Cell\AddressRange;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class XlsxReader
{
    private readonly Worksheet $worksheet;

    /**
     * @var list<string>
     */
    private readonly array $sheetNames;

    public function __construct(string $absolutePath, string $readerType, ?string $sheet = null, bool $isHeaderOnly = false)
    {
        $reader = IOFactory::createReader($readerType);
        $reader->setReadDataOnly(true);

        if ($isHeaderOnly) {
            $reader->setReadFilter(new HeaderRowReadFilter);
        }

        $this->sheetNames = array_values($reader->listWorksheetNames($absolutePath));

        $targetSheet = $sheet ?? ($this->sheetNames[0] ?? null);

        if ($targetSheet !== null) {
            $reader->setLoadSheetsOnly($targetSheet);
        }

        $spreadsheet = $reader->load($absolutePath);
        $worksheet = $targetSheet !== null ? $spreadsheet->getSheetByName($targetSheet) : $spreadsheet->getActiveSheet();

        $this->worksheet = $worksheet ?? $spreadsheet->getActiveSheet();
    }

    public function __destruct()
    {
        $this->worksheet->getParent()?->disconnectWorksheets();
    }

    /**
     * @return list<string>
     */
    public function sheetNames(): array
    {
        return $this->sheetNames;
    }

    /**
     * @return list<string>
     */
    public function header(): array
    {
        $columns = Coordinate::columnIndexFromString($this->worksheet->getHighestColumn(1));

        return $this->trimTrailingEmpty(array_map(
            static fn (mixed $value): string => (string) $value,
            $this->rowValues(1, $columns),
        ));
    }

    /**
     * @return Generator<int, array<string, mixed>>
     */
    public function rows(): Generator
    {
        $header = $this->header();

        if ($header === []) {
            return;
        }

        $columns = count($header);

        foreach ($this->filledDataRows() as $row) {
            $values = $this->rowValues($row, $columns);

            if ($this->isEmptyRow($values)) {
                continue;
            }

            $record = [];

            foreach ($header as $index => $key) {
                $record[$key] = $values[$index] ?? null;
            }

            yield $record;
        }
    }

    /**
     * @return Generator<int, int>
     */
    private function filledDataRows(): Generator
    {
        $lastRow = 1;

        foreach ($this->worksheet->getCellCollection()->getSortedCoordinatesInt() as $position) {
            $row = intdiv($position - 1, AddressRange::MAX_COLUMN_INT) + 1;

            if ($row > $lastRow) {
                $lastRow = $row;

                yield $row;
            }
        }
    }

    /**
     * @return list<mixed>
     */
    private function rowValues(int $row, int $columns): array
    {
        $cells = $this->worksheet->getCellCollection();
        $values = [];

        for ($column = 1; $column <= $columns; $column++) {
            $value = $cells->get(Coordinate::stringFromColumnIndex($column).$row)?->getValue();
            $values[] = $value instanceof RichText ? $value->getPlainText() : $value;
        }

        return $values;
    }

    /**
     * @param  list<string>  $header
     * @return list<string>
     */
    private function trimTrailingEmpty(array $header): array
    {
        while ($header !== [] && trim(end($header)) === '') {
            array_pop($header);
        }

        return $header;
    }

    /**
     * @param  array<int, mixed>  $values
     */
    private function isEmptyRow(array $values): bool
    {
        foreach ($values as $value) {
            if (trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }
}
