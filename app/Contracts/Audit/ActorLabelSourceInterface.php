<?php

declare(strict_types=1);

namespace App\Contracts\Audit;

interface ActorLabelSourceInterface
{
    /**
     * @param  list<string>  $actorIds
     * @return array<string, string>
     */
    public function labels(array $actorIds): array;
}
