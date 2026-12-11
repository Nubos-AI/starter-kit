<?php

declare(strict_types=1);

namespace App\Support\Modules;

use App\Exceptions\Modules\ExtensionPayloadCollisionException;
use App\Models\ObjectType;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantBinder;
use Closure;
use Illuminate\Support\Facades\Log;

class RecordExtensionProbe
{
    public function __construct(
        private readonly RecordExtensions $extensions,
        private readonly TenantBinder $tenants,
    ) {}

    /**
     * @return list<string>
     */
    public function collisions(): array
    {
        $problems = [];

        foreach (Tenant::query()->orderBy('id')->get() as $tenant) {
            $problems = [...$problems, ...$this->tenants->runWith($tenant, fn (Tenant $bound): array => $this->collisionsOf($bound))];
        }

        return array_values(array_unique($problems));
    }

    /**
     * @return list<string>
     */
    private function collisionsOf(Tenant $tenant): array
    {
        $user = User::query()
            ->where('tenant_id', $tenant->getKey())
            ->active()
            ->orderBy('id')
            ->first();

        if (!$user instanceof User) {
            return [];
        }

        $problems = [];

        foreach (ObjectType::query()->orderBy('id')->get() as $objectType) {
            foreach ([
                fn (): array => $this->extensions->form($objectType, $user),
                fn (): array => $this->extensions->index($objectType, $user),
            ] as $probe) {
                $problem = $this->collisionOf($probe, $tenant, $objectType);

                if ($problem !== null) {
                    $problems[] = $problem;
                }
            }
        }

        return $problems;
    }

    /**
     * @param  Closure(): array<string, mixed>  $probe
     */
    private function collisionOf(Closure $probe, Tenant $tenant, ObjectType $objectType): ?string
    {
        try {
            $probe();
        } catch (ExtensionPayloadCollisionException $exception) {
            Log::warning('Record extensions collide on a payload key.', ['tenant_id' => $tenant->getKey(), 'object_type_id' => $objectType->getKey(), 'hook' => $exception->hook, 'key' => $exception->key]);

            return $exception->getMessage();
        }

        return null;
    }
}
