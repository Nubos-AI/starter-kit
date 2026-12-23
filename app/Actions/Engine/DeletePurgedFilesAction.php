<?php

declare(strict_types=1);

namespace App\Actions\Engine;

use App\Exceptions\Engine\PurgedFilesNotDeletedException;
use App\Support\Storage\AttachmentStorage;
use Illuminate\Support\Facades\Log;
use Throwable;

class DeletePurgedFilesAction
{
    public function __construct(private readonly AttachmentStorage $attachmentStorage) {}

    /**
     * @param  list<array{disk: string, path: string}>  $files
     * @param  array<string, string>  $origin
     *
     * @throws PurgedFilesNotDeletedException
     */
    public function execute(array $files, array $origin): int
    {
        $failed = 0;

        foreach ($files as $file) {
            $cause = null;

            try {
                $isDeleted = $this->attachmentStorage->delete($file['disk'], $file['path']);
            } catch (Throwable $exception) {
                $isDeleted = false;
                $cause = $exception::class;
            }

            if ($isDeleted) {
                continue;
            }

            $failed++;

            Log::warning('An attachment file of purged content could not be deleted.', [...$origin, ...$file, 'cause' => $cause]);
        }

        if ($failed > 0) {
            throw new PurgedFilesNotDeletedException($failed);
        }

        return count($files);
    }
}
