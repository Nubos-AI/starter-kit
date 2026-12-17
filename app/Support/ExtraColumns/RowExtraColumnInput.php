<?php

declare(strict_types=1);

namespace App\Support\ExtraColumns;

class RowExtraColumnInput
{
    public function __construct(protected readonly ExtraColumnInput $extraColumns) {}

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(string $rowsKey, string $table): array
    {
        return $this->extraColumns->rules($table, pathPrefix: $this->rowPrefix($rowsKey));
    }

    /**
     * @return array<string, string>
     */
    public function attributes(string $rowsKey, string $table): array
    {
        return $this->extraColumns->attributes($table, pathPrefix: $this->rowPrefix($rowsKey));
    }

    /**
     * @param  array<array-key, mixed>  $row
     * @return array<string, mixed>
     */
    public function values(string $table, array $row): array
    {
        return $this->extraColumns->values($table, $row);
    }

    protected function rowPrefix(string $rowsKey): string
    {
        return "{$rowsKey}.*.";
    }
}
