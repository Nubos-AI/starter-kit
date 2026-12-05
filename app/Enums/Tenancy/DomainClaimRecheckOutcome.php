<?php

declare(strict_types=1);

namespace App\Enums\Tenancy;

enum DomainClaimRecheckOutcome: string
{
    case Confirmed = 'confirmed';

    case Revoked = 'revoked';

    case Unresolved = 'unresolved';

    case Skipped = 'skipped';
}
