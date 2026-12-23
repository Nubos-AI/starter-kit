<?php

declare(strict_types=1);

namespace App\Actions\Retention;

use App\Models\RetentionRule;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class ApproveRetentionRuleAction
{
    public function execute(User $actor, RetentionRule $rule): RetentionRule
    {
        $rule->forceFill([
            'approved_by' => (string) $actor->getKey(),
            'approved_at' => now(),
        ])->save();

        Log::info('Retention rule approved.', ['tenant_id' => $rule->tenant_id, 'category' => $rule->category, 'actor_id' => $actor->getKey()]);

        return $rule;
    }
}
