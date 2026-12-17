<?php

declare(strict_types=1);

namespace App\Actions\Tenancy;

use App\Contracts\Tenancy\DomainClaimHolderInterface;
use App\Enums\Tenancy\DomainPointing;
use App\Support\Tenancy\OwnDomains;
use App\Support\Tenancy\PublicSiteProviders;
use App\Support\Tenancy\TenantDomainClaims;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class VerifyDomainClaimAction
{
    public function __construct(
        private readonly OwnDomains $ownDomains,
        private readonly PublicSiteProviders $sites,
        private readonly TenantDomainClaims $tenantClaims,
        private readonly ReleaseLapsedDomainClaimsAction $releaseLapsedClaims,
    ) {}

    /**
     * @template TClaim of Model
     *
     * @param  DomainClaimHolderInterface<TClaim>  $holder
     * @param  TClaim  $claim
     *
     * @throws ValidationException
     * @throws Throwable
     */
    public function execute(DomainClaimHolderInterface $holder, Model $claim, string $target, ?string $siteKey): void
    {
        $domain = $claim->getAttribute('domain');

        if (!is_string($domain) || $domain === '') {
            throw $this->ownDomains->missing();
        }

        $tenantId = $holder->tenantIdOf($claim);
        $context = ['holder' => $holder::class, 'claim_id' => (string) $claim->getKey(), 'tenant_id' => $tenantId];
        $pointing = $this->ownDomains->pointingOf($domain, $target, $tenantId, $context);
        $isPointing = $pointing === DomainPointing::Pointing;

        if ($isPointing && $siteKey !== null && $this->isHeldBySite($domain, $tenantId, $siteKey)) {
            Log::warning('Own domain is held by another site.', $context);

            throw $this->ownDomains->taken();
        }

        try {
            $releasedClaims = DB::transaction(function () use ($holder, $claim, $domain, $isPointing, $context): int {
                if ($isPointing && !$this->isFreeFor($claim, $domain)) {
                    throw $this->ownDomains->taken();
                }

                if ($holder->claims()->whereKey($claim->getKey())->where('domain', $domain)->lockForUpdate()->first() === null) {
                    Log::warning('Own domain was changed while it was being verified.', $context);

                    throw $this->ownDomains->changed();
                }

                $claim->fill(['domain_verified_at' => $isPointing ? now() : null]);

                if ($claim->isDirty()) {
                    $claim->save();
                }

                return $isPointing ? $holder->claims()->where('domain', $domain)->whereNull('domain_verified_at')->whereKeyNot($claim->getKey())->update(['domain' => null]) : 0;
            });
        } catch (UniqueConstraintViolationException) {
            Log::warning('Own domain was verified elsewhere first.', $context);

            $claim->fill(['domain_verified_at' => null]);

            throw $this->ownDomains->taken();
        }

        Log::info('Own domain verification finished.', [...$context, 'is_pointing' => $isPointing, 'released_claims' => $releasedClaims]);

        if (!$isPointing) {
            throw $this->ownDomains->refusal($pointing, $target);
        }
    }

    /**
     * @throws ValidationException
     * @throws Throwable
     */
    private function isHeldBySite(string $domain, string $tenantId, string $siteKey): bool
    {
        if (!$this->ownDomains->isClaimedBySite($domain, $tenantId, $siteKey)) {
            return false;
        }

        if (!$this->releaseLapsedClaims->execute($this->tenantClaims, $domain) || !$this->sites->releaseLapsedClaims($domain)) {
            return true;
        }

        return $this->ownDomains->isClaimedBySite($domain, $tenantId, $siteKey);
    }

    /**
     * @throws ValidationException
     * @throws Throwable
     */
    private function isFreeFor(Model $claim, string $domain): bool
    {
        if ($claim->getAttribute('domain_verified_at') !== null) {
            return true;
        }

        return $this->releaseLapsedClaims->execute($this->tenantClaims, $domain)
            && $this->sites->releaseLapsedClaims($domain);
    }
}
