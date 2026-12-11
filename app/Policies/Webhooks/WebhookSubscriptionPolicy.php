<?php

declare(strict_types=1);

namespace App\Policies\Webhooks;

use App\Models\User;

class WebhookSubscriptionPolicy
{
    public function manage(User $user): bool
    {
        return $user->isEscalatedAuthority();
    }
}
