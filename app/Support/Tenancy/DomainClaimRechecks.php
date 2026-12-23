<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Contracts\Temporal\ProcessStarterInterface;
use App\Contracts\Tenancy\DomainClaimRecheckWorkflowInterface;
use App\DTOs\Temporal\ProcessStartData;
use App\Support\Temporal\ProcessId;

class DomainClaimRechecks
{
    public static string $process = 'domain-claim-recheck';

    public function __construct(
        private readonly DomainClaimHolders $holders,
        private readonly ProcessStarterInterface $processes,
    ) {}

    /**
     * @return array{started: int, holder_key: string|null, last_claim_id: string|null}
     */
    public function start(?string $holderKey, ?string $afterClaimId, int $limit): array
    {
        $limit = max(1, $limit);
        $holders = $this->holders->all();
        $keys = array_map(static fn ($holder): string => $holder->key(), $holders);
        $position = $holderKey === null ? 0 : array_search($holderKey, $keys, true);

        if (!is_int($position) || !isset($holders[$position])) {
            return ['started' => 0, 'holder_key' => null, 'last_claim_id' => null];
        }

        $holder = $holders[$position];
        $query = $holder->claims();
        $key = $query->getModel()->getQualifiedKeyName();
        $claims = $query
            ->whereNotNull($query->qualifyColumn('domain'))
            ->whereNotNull($query->qualifyColumn('domain_verified_at'))
            ->when($afterClaimId !== null, static fn ($claims) => $claims->where($key, '>', $afterClaimId))
            ->orderBy($key)
            ->limit($limit)
            ->get();

        $started = 0;

        foreach ($claims as $claim) {
            $claimId = (string) $claim->getKey();
            $tenantId = $holder->tenantIdOf($claim);
            $isStarted = $this->processes->start(new ProcessStartData(
                workflow: DomainClaimRecheckWorkflowInterface::class,
                workflowId: ProcessId::forTenant(self::$process, $tenantId, $holder->key(), $claimId),
                arguments: [$holder->key(), $tenantId, $claimId],
            ));

            $started += $isStarted ? 1 : 0;
        }

        $last = $claims->last();

        if ($claims->count() === $limit && $last !== null) {
            return ['started' => $started, 'holder_key' => $holder->key(), 'last_claim_id' => (string) $last->getKey()];
        }

        return ['started' => $started, 'holder_key' => $keys[$position + 1] ?? null, 'last_claim_id' => null];
    }
}
