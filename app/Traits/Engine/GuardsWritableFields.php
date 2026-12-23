<?php

declare(strict_types=1);

namespace App\Traits\Engine;

use App\Models\User;
use App\Support\Audit\ActorDescriptor;
use App\Support\Authorization\FieldVisibilityResolver;
use Illuminate\Auth\Access\AuthorizationException;

trait GuardsWritableFields
{
    /**
     * @param  array<string, mixed>  $inputData
     *
     * @throws AuthorizationException
     */
    private function guardWritableFields(string $objectTypeId, array $inputData, ?User $user, ?ActorDescriptor $externalActor, string $refusalMessage): void
    {
        $forbiddenKeys = $this->forbiddenWriteFieldKeys($objectTypeId, $user, $externalActor);
        $attempted = array_intersect(array_keys($inputData), $forbiddenKeys);

        if ($attempted === []) {
            return;
        }

        throw new AuthorizationException($refusalMessage.implode(', ', $attempted).'.');
    }

    /**
     * @return list<string>
     */
    private function forbiddenWriteFieldKeys(string $objectTypeId, ?User $user, ?ActorDescriptor $externalActor): array
    {
        if ($externalActor instanceof ActorDescriptor) {
            return FieldVisibilityResolver::forRequest()->forbiddenWriteFieldKeysWithoutRoles($objectTypeId);
        }

        if (!$user instanceof User) {
            return [];
        }

        return FieldVisibilityResolver::forRequest()->forbiddenWriteFieldKeys($user, $objectTypeId);
    }
}
