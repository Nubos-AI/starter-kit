<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Contracts\Tenancy\DomainClaimHolderInterface;
use Illuminate\Database\Eloquent\Model;

class DomainClaimHolders
{
    /**
     * @param  iterable<DomainClaimHolderInterface<Model>>  $holders
     */
    public function __construct(private readonly iterable $holders = []) {}

    /**
     * @return list<DomainClaimHolderInterface<Model>>
     */
    public function all(): array
    {
        $holders = [];

        foreach ($this->holders as $holder) {
            $holders[] = $holder;
        }

        return $holders;
    }

    /**
     * @return DomainClaimHolderInterface<Model>|null
     */
    public function byKey(string $key): ?DomainClaimHolderInterface
    {
        foreach ($this->holders as $holder) {
            if ($holder->key() === $key) {
                return $holder;
            }
        }

        return null;
    }
}
