<?php

declare(strict_types=1);

namespace App\Policies\Reminders;

use App\Models\User;

class ReminderTaskPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }
}
