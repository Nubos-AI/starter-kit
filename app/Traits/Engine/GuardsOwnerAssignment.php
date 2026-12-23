<?php

declare(strict_types=1);

namespace App\Traits\Engine;

use App\Models\User;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;

trait GuardsOwnerAssignment
{
    /**
     * @return list<string|Closure>
     */
    private function ownerRules(string $tenantId): array
    {
        return ['nullable', 'string', 'ulid', $this->tenantMembers->of($tenantId)];
    }

    /**
     * @throws AuthorizationException
     */
    private function guardOwnerAssignment(?User $user): void
    {
        if ($user === null || $this->isMachineActorContext()) {
            return;
        }

        if ($user->isEscalatedAuthority()) {
            return;
        }

        throw new AuthorizationException(__('i18n.backend.actions.engine.update_record_action.you_may_not_change_this_record_s_owner'));
    }

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws AuthorizationException
     */
    private function guardExternalAssignment(array $input): void
    {
        if (array_intersect(['owner_id', 'team_id'], array_keys($input)) === []) {
            return;
        }

        throw new AuthorizationException(__('i18n.backend.actions.engine.update_record_action.external_actor_may_not_assign'));
    }

    private function isMachineActorContext(): bool
    {
        $marker = app()->bound('current_machine_actor') ? app('current_machine_actor') : null;

        if (!is_array($marker)) {
            return false;
        }

        $actorId = $marker['id'] ?? null;

        return is_string($actorId) && $actorId !== '';
    }
}
