<?php

declare(strict_types=1);

namespace App\Policies\Notifications;

use App\Enums\Authorization\ObjectTypeAbility;
use App\Models\ObjectType;
use App\Models\User;

class NotificationRulePolicy
{
    public function manage(User $user, ?ObjectType $objectType): bool
    {
        return $objectType instanceof ObjectType
            && $user->hasPermission("{$objectType->slug}.".ObjectTypeAbility::RulesManage->value);
    }
}
