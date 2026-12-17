<?php

declare(strict_types=1);

namespace App\Actions\Tenancy;

use App\Contracts\Tenancy\DomainClaimHolderInterface;
use App\Enums\Tenancy\DomainClaimRecheckOutcome;
use App\Enums\Tenancy\DomainPointing;
use App\Support\Tenancy\DomainClaimHolders;
use App\Support\Tenancy\OwnDomains;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class RecheckDomainClaimAction
{
    public function __construct(
        private readonly DomainClaimHolders $holders,
        private readonly OwnDomains $ownDomains,
    ) {}

    /**
     * @throws Throwable
     */
    public function execute(string $holderKey, string $tenantId, string $claimId): DomainClaimRecheckOutcome
    {
        $context = ['holder' => $holderKey, 'tenant_id' => $tenantId, 'claim_id' => $claimId];
        $holder = $this->holders->byKey($holderKey);
        $claim = $holder?->claimsOfTenant($tenantId)->whereKey($claimId)->first();

        if (!$holder instanceof DomainClaimHolderInterface || $claim === null || $claim->getAttribute('domain_verified_at') === null) {
            return $this->skipped($context);
        }

        $domain = $claim->getAttribute('domain');
        $target = $holder->targetOf($claim);

        if (!is_string($domain) || $domain === '' || $target === null) {
            return $this->skipped($context);
        }

        try {
            $pointing = $this->ownDomains->pointingOf($domain, $target, $tenantId, $context);
        } catch (ValidationException $exception) {
            Log::info('Own domain recheck kept the verification because the domain could not be resolved.', [...$context, 'fields' => array_keys($exception->errors())]);

            return DomainClaimRecheckOutcome::Unresolved;
        }

        if ($pointing === DomainPointing::Pointing) {
            Log::info('Own domain recheck confirmed the verified domain.', $context);

            return DomainClaimRecheckOutcome::Confirmed;
        }

        $revoked = DB::transaction(static function () use ($holder, $tenantId, $claimId, $domain): int {
            $query = $holder->claimsOfTenant($tenantId)->whereKey($claimId);

            return $query
                ->where($query->qualifyColumn('domain'), $domain)
                ->update(['domain_verified_at' => null]);
        });

        Log::warning('Own domain recheck withdrew the verification of a domain that no longer points at the platform.', [...$context, 'pointing' => $pointing->value, 'revoked' => $revoked]);

        return DomainClaimRecheckOutcome::Revoked;
    }

    /**
     * @param  array<string, string>  $context
     */
    private function skipped(array $context): DomainClaimRecheckOutcome
    {
        Log::info('Own domain recheck skipped a claim without a verified domain.', $context);

        return DomainClaimRecheckOutcome::Skipped;
    }
}
