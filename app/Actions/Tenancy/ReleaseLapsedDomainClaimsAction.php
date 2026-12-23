<?php

declare(strict_types=1);

namespace App\Actions\Tenancy;

use App\Contracts\Tenancy\DomainClaimHolderInterface;
use App\Enums\Tenancy\DomainPointing;
use App\Support\Tenancy\OwnDomains;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class ReleaseLapsedDomainClaimsAction
{
    public function __construct(private readonly OwnDomains $ownDomains) {}

    /**
     * @template TClaim of Model
     *
     * @param  DomainClaimHolderInterface<TClaim>  $holder
     *
     * @throws ValidationException
     * @throws Throwable
     */
    public function execute(DomainClaimHolderInterface $holder, string $domain): bool
    {
        $claims = $holder->claims()->where('domain', $domain)->whereNotNull('domain_verified_at')->get();

        foreach ($claims as $claim) {
            $target = $holder->targetOf($claim);
            $context = ['holder' => $holder::class, 'claim_id' => (string) $claim->getKey(), 'tenant_id' => $holder->tenantIdOf($claim)];

            if ($target !== null && $this->ownDomains->pointingOf($domain, $target, $holder->tenantIdOf($claim), $context) === DomainPointing::Pointing) {
                Log::info('A verified own domain claim still verifies and was kept.', ['domain' => $domain, ...$context]);

                return false;
            }
        }

        DB::transaction(static function () use ($holder, $claims, $domain): void {
            foreach ($claims as $claim) {
                $released = $holder->claims()->whereKey($claim->getKey())->where('domain', $domain)->update(['domain' => null, 'domain_verified_at' => null]);

                if ($released === 0) {
                    continue;
                }

                Log::info('A lapsed verified own domain claim was superseded.', ['domain' => $domain, 'holder' => $holder::class, 'claim_id' => (string) $claim->getKey(), 'tenant_id' => $holder->tenantIdOf($claim)]);
            }
        });

        return true;
    }
}
