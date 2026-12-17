<?php

declare(strict_types=1);

namespace App\Policies\Modules;

use App\Models\User;

class UiExtensionSettingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('ui-extensions.manage');
    }

    public function update(User $user): bool
    {
        return $user->hasPermission('ui-extensions.manage');
    }
}
