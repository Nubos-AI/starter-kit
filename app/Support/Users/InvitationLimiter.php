<?php

declare(strict_types=1);

namespace App\Support\Users;

use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InvitationLimiter
{
    public int $addressDecaySeconds = 86400;

    public int $tenantDecaySeconds = 3600;

    private string $tenantReason = 'i18n.backend.support.users.invitation_limiter.too_many_invitations_please_try_again_in_minutes';

    private string $addressReason = 'i18n.backend.support.users.invitation_limiter.too_many_invitations_were_requested_for_these_addresses';

    public function __construct(
        private readonly RateLimiter $limiter,
        private readonly Repository $config,
    ) {}

    /**
     * @param  list<string>  $addresses
     *
     * @throws ValidationException
     */
    public function reserve(string $tenantId, array $addresses, string $field): void
    {
        $this->reserveForTenant($tenantId, count($addresses), $field);

        $keys = [];
        $exhausted = [];

        foreach ($addresses as $address) {
            $key = $this->addressKey($address);
            $keys[] = $key;

            if ($this->limiter->increment($key, $this->addressDecaySeconds) > $this->maxPerAddress()) {
                $exhausted[] = $address;
            }
        }

        if ($exhausted === []) {
            return;
        }

        foreach ($keys as $key) {
            $this->limiter->decrement($key, $this->addressDecaySeconds);
        }

        $this->limiter->decrement($this->tenantKey($tenantId), $this->tenantDecaySeconds, count($addresses));

        Log::info('An invitation was refused because an address exceeded its daily limit.', ['tenant_id' => $tenantId, 'count' => count($exhausted)]);

        throw ValidationException::withMessages([$field => __($this->addressReason, ['value1' => implode(', ', $exhausted)])]);
    }

    /**
     * @throws ValidationException
     */
    private function reserveForTenant(string $tenantId, int $count, string $field): void
    {
        $key = $this->tenantKey($tenantId);

        if ($this->limiter->increment($key, $this->tenantDecaySeconds, $count) <= $this->maxPerTenant()) {
            return;
        }

        $this->limiter->decrement($key, $this->tenantDecaySeconds, $count);

        Log::info('An invitation was refused because the tenant exceeded its hourly limit.', ['tenant_id' => $tenantId, 'count' => $count]);

        throw ValidationException::withMessages([$field => __($this->tenantReason, ['value1' => max(1, (int) ceil($this->limiter->availableIn($key) / 60))])]);
    }

    private function maxPerAddress(): int
    {
        return (int) $this->config->get('users.invitation.max_per_address_per_day');
    }

    private function maxPerTenant(): int
    {
        return (int) $this->config->get('users.invitation.max_per_tenant_per_hour');
    }

    private function addressKey(string $address): string
    {
        $hash = hash('sha256', Str::lower(trim($address)));

        return "invitation-address:{$hash}";
    }

    private function tenantKey(string $tenantId): string
    {
        return "invitation-tenant:{$tenantId}";
    }
}
