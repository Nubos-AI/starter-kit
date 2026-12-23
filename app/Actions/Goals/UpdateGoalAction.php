<?php

declare(strict_types=1);

namespace App\Actions\Goals;

use App\Models\Goal;
use App\Models\User;
use App\Support\ExtraColumns\ExtraColumnInput;
use App\Support\Goals\GoalDefinitionValidator;
use App\Support\Goals\GoalInputRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

class UpdateGoalAction
{
    public function __construct(
        private readonly GoalDefinitionValidator $definitionValidator,
        private readonly ExtraColumnInput $extraColumns,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws AuthorizationException
     * @throws ValidationException
     * @throws Throwable
     */
    public function execute(User $actor, Goal $goal, array $input): Goal
    {
        Gate::forUser($actor)->authorize('update', $goal);

        $table = $goal->getTable();
        $validated = Validator::make(
            $input,
            [...GoalInputRules::rules(), ...$this->extraColumns->rules($table)],
            [],
            $this->extraColumns->attributes($table),
        )->validate();

        $this->definitionValidator->validate($actor, $validated);

        $extraValues = $this->extraColumns->values($table, $validated);

        return DB::transaction(static function () use ($goal, $validated, $extraValues): Goal {
            $goal->fill([...GoalInputRules::attributes($validated), ...$extraValues]);

            $goal->save();

            return $goal;
        });
    }
}
