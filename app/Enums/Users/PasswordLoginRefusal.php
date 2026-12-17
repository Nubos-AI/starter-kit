<?php

declare(strict_types=1);

namespace App\Enums\Users;

enum PasswordLoginRefusal: string
{
    case UnknownAccount = 'unknown_account';

    case Status = 'status';

    case Password = 'password';

    case SsoEnforced = 'sso_enforced';

    case UnverifiedEmail = 'unverified_email';
}
