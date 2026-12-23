<?php

declare(strict_types=1);

namespace App\Support\Validation;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class MaxEncodedSizeRule implements ValidationRule
{
    public function __construct(private readonly int $maxBytes) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null) {
            return;
        }

        $encoded = json_encode($value);

        if ($encoded === false || strlen($encoded) > $this->maxBytes) {
            $fail(__('i18n.backend.support.validation.max_encoded_size_rule.the_content_is_too_large'));
        }
    }
}
