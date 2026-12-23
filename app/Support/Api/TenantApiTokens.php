<?php

declare(strict_types=1);

namespace App\Support\Api;

use App\Models\User;
use App\Support\Http\IdentifierList;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Laravel\Sanctum\PersonalAccessToken;

class TenantApiTokens
{
    /**
     * @return Builder<PersonalAccessToken>
     */
    public function of(string $tenantId): Builder
    {
        return $this->heldByUsers()->whereIn('tokenable_id', $this->holderIds($tenantId));
    }

    /**
     * @param  Collection<int, PersonalAccessToken>  $tokens
     * @return list<string>
     */
    public function keysWithin(Collection $tokens, ?string $tenantId): array
    {
        $keys = IdentifierList::from($tokens->map(static fn (PersonalAccessToken $token): mixed => $token->getKey())->all());

        if ($tenantId === null || $keys === []) {
            return $keys;
        }

        return IdentifierList::from($this->of($tenantId)->whereKey($keys)->pluck('id')->all());
    }

    public function actingTenantIdOf(Request $request): ?string
    {
        $user = $request->user();

        return $user instanceof User ? $user->tenant_id : null;
    }

    public function otherTenantRotationRefusal(): string
    {
        return __('i18n.backend.support.api.tenant_api_tokens.belongs_to_another_tenant');
    }

    /**
     * @return Builder<PersonalAccessToken>
     */
    protected function heldByUsers(): Builder
    {
        return PersonalAccessToken::query()->where('tokenable_type', (new User)->getMorphClass());
    }

    /**
     * @return Builder<User>
     */
    protected function holderIds(string $tenantId): Builder
    {
        return User::query()->select('id')->where('tenant_id', $tenantId);
    }
}
