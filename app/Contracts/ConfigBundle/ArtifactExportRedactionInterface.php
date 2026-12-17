<?php

declare(strict_types=1);

namespace App\Contracts\ConfigBundle;

interface ArtifactExportRedactionInterface
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function redactedForExport(string $kind, array $payload): array;
}
