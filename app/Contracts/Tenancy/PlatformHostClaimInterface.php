<?php

declare(strict_types=1);

namespace App\Contracts\Tenancy;

interface PlatformHostClaimInterface
{
    public function claims(string $host): bool;
}
