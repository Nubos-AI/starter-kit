<?php

declare(strict_types=1);

namespace App\Support\Users;

use App\Models\User;

class RegisteredEmailDirectory
{
    public function accountFor(string $email): ?User
    {
        return User::withTrashed()
            ->where('email', $email)
            ->first();
    }

    public function signInAccountFor(string $field, string $login): ?User
    {
        return User::query()
            ->where($field, $login)
            ->where('is_service', false)
            ->first();
    }

    public function signInAccountByKeyOrFail(string $id): User
    {
        return User::query()
            ->where('is_service', false)
            ->whereKey($id)
            ->firstOrFail();
    }
}
