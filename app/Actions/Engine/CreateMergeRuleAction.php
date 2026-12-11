<?php

declare(strict_types=1);

namespace App\Actions\Engine;

use App\Models\MergeRule;
use App\Models\ObjectType;
use App\Support\Engine\MergeRuleValidator;
use App\Support\ExtraColumns\ExtraColumnInput;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CreateMergeRuleAction
{
    public function __construct(
        private readonly MergeRuleValidator $ruleValidator,
        private readonly ExtraColumnInput $extraColumns,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function execute(ObjectType $objectType, array $input): MergeRule
    {
        $table = (new MergeRule)->getTable();
        $validated = Validator::make(
            $input,
            [...$this->ruleValidator->rules($objectType, null), ...$this->extraColumns->rules($table)],
            [],
            $this->extraColumns->attributes($table),
        )->validate();

        $this->ruleValidator->assertValid($objectType, $validated, null);

        return MergeRule::query()->create([
            ...$this->ruleValidator->normalize($validated),
            'object_type_id' => $objectType->getKey(),
            ...$this->extraColumns->values($table, $validated),
        ]);
    }
}
