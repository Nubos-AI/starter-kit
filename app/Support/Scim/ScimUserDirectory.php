<?php

declare(strict_types=1);

namespace App\Support\Scim;

use App\DTOs\Scim\ScimFilter;
use App\Enums\Sso\IdentityProvider;
use App\Models\User;
use App\Models\UserIdentity;
use App\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ScimUserDirectory
{
    /**
     * @var list<string>
     */
    public static array $filterableAttributes = ['username', 'externalid', 'emails.value'];

    /**
     * @return Builder<User>
     */
    public function query(string $tenantId, ?ScimFilter $filter = null): Builder
    {
        $query = $this->tenantUsers($tenantId)->where('users.is_service', false);

        if ($filter === null) {
            return $query;
        }

        if ($filter->attribute === 'externalid') {
            return $query->whereHas('identities', function (Builder $identities) use ($tenantId, $filter): void {
                $this->scopeToScimIdentities($identities, $tenantId);

                $identities->where('subject', $filter->value);
            });
        }

        return $query->where('users.email', Str::lower($filter->value));
    }

    /**
     * @return array{0: int, 1: Collection<int, User>}
     */
    public function page(string $tenantId, ?ScimFilter $filter, int $offset, int $limit): array
    {
        $query = $this->query($tenantId, $filter);
        $total = (clone $query)->count();

        if ($limit === 0) {
            return [$total, new Collection];
        }

        return [$total, $this->withRelations($query, $tenantId)->orderBy('users.id')->offset($offset)->limit($limit)->get()];
    }

    public function find(string $tenantId, string $userId): ?User
    {
        if (!Str::isUlid($userId)) {
            return null;
        }

        return $this->withRelations($this->query($tenantId), $tenantId)->whereKey($userId)->first();
    }

    /**
     * @param  list<string>  $userIds
     * @return Collection<int, User>
     */
    public function findMany(string $tenantId, array $userIds): Collection
    {
        if ($userIds === []) {
            return new Collection;
        }

        return $this->query($tenantId)->whereKey($userIds)->get();
    }

    public function sharesIdentityElsewhere(User $user): bool
    {
        return false;
    }

    /**
     * @return Builder<User>
     */
    protected function tenantUsers(string $tenantId): Builder
    {
        return User::query()->where('users.tenant_id', $tenantId);
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    private function withRelations(Builder $query, string $tenantId): Builder
    {
        return $query->with([
            'identities' => fn (HasMany $identities) => $this->scopeToScimIdentities($identities, $tenantId),
            'teams',
        ]);
    }

    /**
     * @param  Builder<UserIdentity>|HasMany<UserIdentity, User>  $identities
     */
    private function scopeToScimIdentities(Builder|HasMany $identities, string $tenantId): void
    {
        $identities
            ->withoutGlobalScope(TenantScope::class)
            ->where('user_identities.tenant_id', $tenantId)
            ->where('provider', IdentityProvider::Scim->value);
    }
}
