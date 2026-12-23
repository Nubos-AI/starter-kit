<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Closure;
use Illuminate\Support\Str;

class TenantMemberRule
{
    public function __construct(private readonly TenantUserIdResolver $tenantUserIds) {}

    /**
     * @return Closure(string, mixed, Closure): void
     */
    public function of(string $tenantId): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($tenantId): void {
            if (is_string($value) && Str::isUlid($value) && $this->tenantUserIds->resolve($tenantId, [$value]) === []) {
                $fail('validation.exists')->translate();
            }
        };
    }
}
