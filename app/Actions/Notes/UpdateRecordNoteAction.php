<?php

declare(strict_types=1);

namespace App\Actions\Notes;

use App\Models\RecordNote;
use App\Support\ExtraColumns\ExtraColumnInput;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Throwable;

class UpdateRecordNoteAction
{
    public function __construct(private readonly ExtraColumnInput $extraColumns) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws Throwable
     */
    public function execute(RecordNote $note, array $input): RecordNote
    {
        $body = $input['body'] ?? null;

        $table = $note->getTable();

        $validated = Validator::make(
            [
                'body' => is_string($body) ? trim($body) : $body,
                ...Arr::only($input, [ExtraColumnInput::$payloadKey]),
            ],
            [
                'body' => ['required', 'string', 'max:10000'],
                ...$this->extraColumns->rules($table),
            ],
            [],
            $this->extraColumns->attributes($table),
        )->validate();

        $attributes = [
            'body' => $validated['body'],
            ...$this->extraColumns->values($table, $validated),
        ];

        return DB::transaction(function () use ($note, $attributes): RecordNote {
            $note->fill($attributes)->save();

            return $note->refresh();
        });
    }
}
