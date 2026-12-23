<?php

declare(strict_types=1);

namespace App\Actions\Skills;

use App\Models\Skill;
use App\Support\ExtraColumns\ExtraColumnInput;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class UpdateSkillAction
{
    public function __construct(
        private readonly SyncSkillUsersAction $syncSkillUsers,
        private readonly ExtraColumnInput $extraColumns,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     * @throws Throwable
     */
    public function execute(Skill $skill, array $input): Skill
    {
        $table = $skill->getTable();

        $validated = Validator::make($input, [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('skills', 'name')
                    ->where('tenant_id', $skill->tenant_id)
                    ->whereNull('deleted_at')
                    ->ignore($skill->getKey()),
            ],
            'user_ids' => ['sometimes', 'array'],
            'user_ids.*' => ['string', 'ulid'],
            ...$this->extraColumns->rules($table),
        ], [], $this->extraColumns->attributes($table))->validate();

        $holderIds = array_key_exists('user_ids', $validated)
            ? $this->syncSkillUsers->holderIdsFor($skill, $validated['user_ids'])
            : null;

        $attributes = ['name' => (string) $validated['name'], ...$this->extraColumns->values($table, $validated)];

        return DB::transaction(static function () use ($skill, $attributes, $holderIds): Skill {
            $skill->fill($attributes);
            $skill->save();

            if ($holderIds !== null) {
                $skill->users()->sync($holderIds);
            }

            return $skill;
        });
    }
}
