<?php

declare(strict_types=1);

namespace App\Support\Users;

use App\Models\ScimToken;
use App\Models\User;
use Illuminate\Session\SessionManager;
use Laravel\Sanctum\PersonalAccessToken;

class UserSessionInvalidator
{
    public function __construct(
        private readonly UserSessionRegistry $registry,
        private readonly SessionManager $sessions,
    ) {}

    public function invalidate(User $user, ?string $keptSessionId = null): void
    {
        $this->endInteractiveSessions($user, $keptSessionId);

        $user->tokens()->delete();

        PersonalAccessToken::query()
            ->where('creator_id', $user->getKey())
            ->delete();

        ScimToken::withoutTenantScope()
            ->where('created_by_id', $user->getKey())
            ->delete();
    }

    public function endInteractiveSessions(User $user, ?string $keptSessionId = null): void
    {
        $handler = $this->sessions->driver()->getHandler();
        $kept = [];

        foreach ($this->registry->sessionIdsOf($user) as $sessionId) {
            if ($sessionId === $keptSessionId) {
                $kept[] = $sessionId;

                continue;
            }

            $handler->destroy($sessionId);
        }

        $this->registry->replace($user, $kept);

        $user->forceFill(['remember_token' => null])->save();
    }
}
