<?php

declare(strict_types=1);

namespace App\Support\Authorization;

use App\Models\User;
use App\Support\Tenancy\TenantBinder;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class InternalViewers
{
    public function __construct(
        private readonly TenantBinder $tenants,
        private readonly Gate $gate,
    ) {}

    public function isInternal(Request $request, Model $subject, string $tenantId): bool
    {
        $user = $request->user();

        if (!$user instanceof User || $user->tenant_id !== $tenantId) {
            return false;
        }

        $isInternal = $this->tenants->run($tenantId, fn (): bool => $this->gate->forUser($user)->allows('view', $subject));

        if ($isInternal) {
            Log::info('A public link was opened by a member of its tenant and is not counted as viewed.', ['tenant_id' => $tenantId, 'subject' => $subject::class, 'subject_id' => (string) $subject->getKey(), 'user_id' => (string) $user->getKey()]);
        }

        return $isInternal;
    }
}
