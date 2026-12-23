<?php

declare(strict_types=1);

namespace App\Support\Import;

use App\Models\TenantSetting;
use App\Models\User;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;

class ImportReaderFactory
{
    /**
     * @var array<string, string>
     */
    private array $spreadsheetReaderTypes = [
        'xlsx' => 'Xlsx',
        'xls' => 'Xls',
    ];

    public function __construct(
        private readonly FileFormatDetector $fileFormatDetector,
        private readonly Repository $config,
    ) {}

    public function uploadDisk(): string
    {
        return (string) $this->config->get('filesystems.default', 'local');
    }

    public function uploadDirectory(User $user): string
    {
        return "imports/{$user->tenant_id}/{$user->getKey()}";
    }

    public function make(string $disk, string $path, string $format, ?string $sheet, User $user): CsvReader|XlsxReader
    {
        $storage = Storage::disk($disk);

        if (!$this->isOwnUpload($disk, $path, $user) || !$storage->exists($path)) {
            throw ValidationException::withMessages([
                'file' => __('i18n.backend.support.import.import_reader_factory.the_uploaded_file_was_not_found'),
            ]);
        }

        $setting = TenantSetting::forTenant((string) $user->tenant_id);

        $this->assertWithinByteLimit($storage->size($path), $setting->import_max_file_bytes);

        $localCopy = $this->localCopy($storage, $path);

        try {
            return match (mb_strtolower($format)) {
                'xlsx', 'xls' => $this->makeXlsxReader($localCopy, $this->spreadsheetReaderType(pathinfo($path, PATHINFO_EXTENSION)), $sheet, $setting->import_max_rows),
                default => $this->makeCsvReader($localCopy, $setting->import_max_rows),
            };
        } finally {
            unlink($localCopy);
        }
    }

    /**
     * @return array{sheets: list<string>, header: list<string>}
     *
     * @throws ValidationException
     */
    public function previewSpreadsheet(string $absolutePath, string $extension, int $maxRows): array
    {
        $readerType = $this->spreadsheetReaderType($extension);

        $this->assertXlsxRowsWithinLimit($absolutePath, $readerType, null, $maxRows);

        $reader = new XlsxReader($absolutePath, $readerType, null, true);

        return ['sheets' => $reader->sheetNames(), 'header' => $reader->header()];
    }

    /**
     * @throws ValidationException
     */
    public function assertWithinByteLimit(int $bytes, int $maxBytes): void
    {
        if ($bytes > $maxBytes) {
            throw ValidationException::withMessages([
                'file' => __('i18n.backend.support.import.import_reader_factory.the_file_exceeds_the_size_limit_of_bytes', ['value1' => $maxBytes]),
            ]);
        }
    }

    /**
     * @param  list<string>  $header
     *
     * @throws ValidationException
     */
    public function assertHeaderWithinLimit(array $header): void
    {
        $maxColumns = (int) $this->config->get('engine.import.max_columns');

        if (count($header) > $maxColumns) {
            throw ValidationException::withMessages([
                'file' => __('i18n.backend.support.import.import_reader_factory.the_file_exceeds_the_limit_of_columns', ['value1' => $maxColumns]),
            ]);
        }
    }

    /**
     * @throws RuntimeException
     */
    private function localCopy(Filesystem $storage, string $path): string
    {
        $source = $storage->readStream($path);

        if (!is_resource($source)) {
            throw new RuntimeException('The uploaded import file could not be streamed for reading.');
        }

        $copy = tempnam(sys_get_temp_dir(), 'import_');

        try {
            if ($copy === false) {
                throw new RuntimeException('No temporary copy of the uploaded import file could be created.');
            }

            $this->copyStream($source, $copy);
        } catch (RuntimeException $exception) {
            if (is_string($copy) && is_file($copy)) {
                unlink($copy);
            }

            Log::warning('An uploaded import file could not be copied for reading.', ['exception' => $exception::class]);

            throw $exception;
        } finally {
            fclose($source);
        }

        return $copy;
    }

    /**
     * @param  resource  $source
     *
     * @throws RuntimeException
     */
    private function copyStream($source, string $copy): void
    {
        $target = fopen($copy, 'wb');

        if ($target === false) {
            throw new RuntimeException('The temporary copy of the uploaded import file could not be opened.');
        }

        $copiedBytes = stream_copy_to_stream($source, $target);
        fclose($target);

        if ($copiedBytes === false) {
            throw new RuntimeException('The uploaded import file could not be copied for reading.');
        }
    }

    private function isOwnUpload(string $disk, string $path, User $user): bool
    {
        $directory = $this->uploadDirectory($user).'/';

        return $disk === $this->uploadDisk()
            && Str::startsWith($path, $directory)
            && !Str::contains(Str::after($path, $directory), ['/', '\\', '..']);
    }

    private function makeCsvReader(string $absolutePath, int $maxRows): CsvReader
    {
        $this->assertCsvRowsWithinLimit($absolutePath, $maxRows);

        $suggestion = $this->fileFormatDetector->detect($absolutePath);
        $reader = new CsvReader($absolutePath, $suggestion->delimiter, $suggestion->encoding);

        $this->assertUsableHeader($reader->header());

        return $reader;
    }

    /**
     * @throws ValidationException
     */
    private function spreadsheetReaderType(string $extension): string
    {
        $readerType = $this->spreadsheetReaderTypes[mb_strtolower($extension)] ?? null;

        if ($readerType === null) {
            throw ValidationException::withMessages([
                'file' => __('i18n.backend.http.controllers.import.import_uploads_controller.only_csv_and_xlsx_files_are_supported'),
            ]);
        }

        return $readerType;
    }

    private function makeXlsxReader(string $absolutePath, string $readerType, ?string $sheet, int $maxRows): XlsxReader
    {
        $this->assertXlsxRowsWithinLimit($absolutePath, $readerType, $sheet, $maxRows);

        $reader = new XlsxReader($absolutePath, $readerType, $sheet);

        $this->assertUsableHeader($reader->header());

        return $reader;
    }

    private function assertXlsxRowsWithinLimit(string $absolutePath, string $readerType, ?string $sheet, int $maxRows): void
    {
        $reader = IOFactory::createReader($readerType);
        $reader->setReadDataOnly(true);

        $sheetNames = array_values($reader->listWorksheetNames($absolutePath));
        $targetSheet = $sheet ?? ($sheetNames[0] ?? null);

        $totalRows = 0;

        foreach ($reader->listWorksheetInfo($absolutePath) as $entry) {
            if ($targetSheet === null || $entry['worksheetName'] === $targetSheet) {
                $totalRows = $entry['totalRows'];

                break;
            }
        }

        if ($totalRows > $maxRows + 1) {
            throw ValidationException::withMessages([
                'file' => __('i18n.backend.support.import.import_reader_factory.the_file_exceeds_the_limit_of_data_rows', ['value1' => $maxRows]),
            ]);
        }
    }

    private function assertCsvRowsWithinLimit(string $absolutePath, int $maxRows): void
    {
        $handle = @fopen($absolutePath, 'rb');

        if ($handle === false) {
            return;
        }

        $limit = $maxRows + 1;
        $lines = 0;

        while (!feof($handle)) {
            $line = fgets($handle);

            if ($line === false) {
                break;
            }

            if (trim($line) === '') {
                continue;
            }

            $lines++;

            if ($lines > $limit) {
                fclose($handle);

                throw ValidationException::withMessages([
                    'file' => __('i18n.backend.support.import.import_reader_factory.the_file_exceeds_the_limit_of_data_rows', ['value1' => $maxRows]),
                ]);
            }
        }

        fclose($handle);
    }

    /**
     * @param  list<string>  $header
     */
    private function assertUsableHeader(array $header): void
    {
        $this->assertHeaderWithinLimit($header);

        $normalized = array_map(static fn (string $value): string => trim($value), $header);
        $nonEmpty = array_filter($normalized, static fn (string $value): bool => $value !== '');

        if (count($nonEmpty) !== count($normalized) || $normalized !== array_values(array_unique($normalized))) {
            throw ValidationException::withMessages([
                'file' => __('i18n.backend.support.import.import_reader_factory.the_header_contains_duplicate_or_ambiguous_column_names'),
            ]);
        }
    }
}
