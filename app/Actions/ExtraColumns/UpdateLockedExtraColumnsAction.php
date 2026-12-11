<?php

declare(strict_types=1);

namespace App\Actions\ExtraColumns;

use App\Support\ExtraColumns\ExtraColumnInput;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class UpdateLockedExtraColumnsAction
{
    public function __construct(protected readonly ExtraColumnInput $input) {}

    /**
     * @template TModel of Model
     *
     * @param  TModel  $model
     * @param  array<array-key, mixed>  $input
     * @return TModel
     *
     * @throws ValidationException
     * @throws Throwable
     */
    public function execute(Model $model, array $input): Model
    {
        $values = $this->input->validated($model->getTable(), $input, isLocked: true);

        if ($values === []) {
            return $model;
        }

        DB::transaction(static function () use ($model, $values): void {
            $model->fill($values)->save();
        });

        Log::info('Extra columns of a locked record updated.', [
            'table' => $model->getTable(),
            'id' => (string) $model->getKey(),
            'columns' => array_keys($values),
        ]);

        return $model;
    }
}
