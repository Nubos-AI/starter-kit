<?php

declare(strict_types=1);

namespace App\Actions\Aging;

use App\Models\AgingRule;
use App\Models\ObjectType;
use App\Support\Aging\AgingRuleValidator;
use App\Support\ExtraColumns\ExtraColumnInput;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CreateAgingRuleAction
{
    public function __construct(
        private readonly AgingRuleValidator $ruleValidator,
        private readonly ExtraColumnInput $extraColumns,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function execute(ObjectType $objectType, array $input): AgingRule
    {
        $table = (new AgingRule)->getTable();
        $validated = Validator::make(
            $input,
            [...$this->ruleValidator->rules($objectType, null), ...$this->extraColumns->rules($table)],
            [],
            $this->extraColumns->attributes($table),
        )->validate();

        $this->ruleValidator->assertValid($objectType, $validated, null);

        return AgingRule::query()->create([
            ...$this->ruleValidator->normalize($validated),
            ...$this->extraColumns->values($table, $validated),
            'object_type_id' => $objectType->getKey(),
        ]);
    }
}
