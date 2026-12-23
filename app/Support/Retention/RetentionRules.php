<?php

declare(strict_types=1);

namespace App\Support\Retention;

use App\DTOs\Retention\RetentionRuleData;
use App\Enums\Retention\RetentionMode;
use App\Models\RetentionRule;

class RetentionRules
{
    public function for(string $category): RetentionRuleData
    {
        $rule = RetentionRule::query()->where('category', $category)->first();

        if ($rule instanceof RetentionRule) {
            return new RetentionRuleData($category, $rule->mode, $rule->retain_days, $rule->is_enabled && $rule->approved_at !== null);
        }

        $default = config("retention.categories.{$category}");
        $default = is_array($default) ? $default : [];
        $days = $default['retain_days'] ?? null;

        return new RetentionRuleData(
            $category,
            RetentionMode::tryFrom((string) ($default['mode'] ?? '')) ?? RetentionMode::Delete,
            is_int($days) ? $days : null,
            ($default['is_enabled'] ?? false) === true,
        );
    }
}
