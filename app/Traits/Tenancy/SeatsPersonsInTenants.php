<?php

declare(strict_types=1);

namespace App\Traits\Tenancy;

use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

trait SeatsPersonsInTenants
{
    public function seat(User $person, string $tenantId): User
    {
        return $this->seatInTeam($person, $tenantId, $this->firstTeamIn($person, $tenantId));
    }

    public function firstTeamIn(User $person, string $tenantId): ?string
    {
        $teamId = Team::withoutTenantScope()
            ->where('teams.tenant_id', $tenantId)
            ->whereHas('users', static fn (Builder $members): Builder => $members->whereKey($person->getKey()))
            ->orderBy('teams.id')
            ->value('teams.id');

        return is_string($teamId) ? $teamId : null;
    }

    protected function seatInTeam(User $person, string $tenantId, ?string $teamId): User
    {
        $person->setAttribute('tenant_id', $tenantId);
        $person->setAttribute('current_team_id', $teamId);
        $person->syncOriginalAttributes(['tenant_id', 'current_team_id']);
        $person->unsetRelation('tenant');
        $person->unsetRelation('currentTeam');
        $person->forgetResolvedRoles();

        return $person;
    }
}
