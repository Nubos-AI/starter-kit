<?php

declare(strict_types=1);

namespace App\Actions\Engine;

use App\Models\MergeRule;
use App\Models\ObjectType;
use App\Support\Engine\MergeRuleValidator;
use App\Support\ExtraColumns\ExtraColumnInput;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class UpdateMergeRuleAction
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
    public function execute(MergeRule $rule, array $input): MergeRule
    {
        $objectType = ObjectType::query()->whereKey($rule->object_type_id)->firstOrFail();

        $table = $rule->getTable();
        $validated = Validator::make(
            $input,
            [...$this->ruleValidator->rules($objectType, $rule), ...$this->extraColumns->rules($table)],
            [],
            $this->extraColumns->attributes($table),
        )->validate();

        $this->ruleValidator->assertValid($objectType, $validated, $rule);

        $rule->update([
            ...$this->ruleValidator->normalize($validated),
            ...$this->extraColumns->values($table, $validated),
        ]);

        return $rule;
    }
}
