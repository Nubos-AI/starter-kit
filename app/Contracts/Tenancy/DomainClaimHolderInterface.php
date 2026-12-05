<?php

declare(strict_types=1);

namespace App\Contracts\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @template TClaim of Model
 */
interface DomainClaimHolderInterface
{
    public function key(): string;

    /**
     * @return Builder<TClaim>
     */
    public function claims(): Builder;

    /**
     * @return Builder<TClaim>
     */
    public function claimsOfTenant(string $tenantId): Builder;

    /**
     * @param  TClaim  $claim
     */
    public function targetOf(Model $claim): ?string;

    /**
     * @param  TClaim  $claim
     */
    public function tenantIdOf(Model $claim): string;
}
