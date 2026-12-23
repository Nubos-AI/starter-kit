<?php

declare(strict_types=1);

namespace App\Enums\Retention;

enum RetentionMode: string
{
    case Delete = 'delete';

    case Anonymize = 'anonymize';

    case Restrict = 'restrict';
}
