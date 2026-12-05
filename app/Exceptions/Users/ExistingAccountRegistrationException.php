<?php

declare(strict_types=1);

namespace App\Exceptions\Users;

use App\Models\User;
use RuntimeException;

class ExistingAccountRegistrationException extends RuntimeException
{
    public function __construct(public readonly User $account)
    {
        parent::__construct('A registration was submitted for an email address that already belongs to an account.');
    }

    public static function for(User $account): self
    {
        return new self($account);
    }
}
