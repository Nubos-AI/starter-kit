<?php

declare(strict_types=1);

namespace App\Support\Storage;

use Illuminate\Database\Query\Builder;

class StoredFiles
{
    /**
     * @return list<array{disk: string, path: string}>
     */
    public static function of(Builder $attachments): array
    {
        $files = [];

        foreach ($attachments->get(['disk', 'path']) as $file) {
            $files[] = ['disk' => (string) $file->disk, 'path' => (string) $file->path];
        }

        return $files;
    }

    /**
     * @return list<array{disk: string, path: string}>
     */
    public static function fromPayload(mixed $payload): array
    {
        $files = [];

        foreach ((array) $payload as $file) {
            if (is_array($file) && isset($file['disk'], $file['path'])) {
                $files[] = ['disk' => (string) $file['disk'], 'path' => (string) $file['path']];
            }
        }

        return $files;
    }
}
