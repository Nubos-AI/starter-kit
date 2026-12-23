<?php

declare(strict_types=1);

namespace App\Actions\Governance;

use App\Models\AbsenceDelegation;
use App\Models\User;
use App\Support\ExtraColumns\ExtraColumnInput;
use App\Support\Governance\AbsenceDelegationAccessGuard;
use App\Support\Governance\AbsenceOverlapGuard;
use App\Support\Tenancy\TenantMemberRule;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class UpdateAbsenceDelegationAction
{
    public function __construct(
        private readonly AbsenceOverlapGuard $guard,
        private readonly AbsenceDelegationAccessGuard $accessGuard,
        private readonly ExtraColumnInput $extraColumns,
        private readonly TenantMemberRule $tenantMembers,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws AuthorizationException
     * @throws ValidationException
     * @throws Throwable
     */
    public function execute(User $actor, AbsenceDelegation $delegation, array $input): AbsenceDelegation
    {
        Gate::forUser($actor)->authorize('update', $delegation);

        $tenantId = $delegation->tenant_id;
        $userId = $delegation->user_id;

        $table = $delegation->getTable();

        $validated = Validator::make($input, [
            'delegateId' => [
                'required',
                'string',
                'ulid',
                Rule::notIn([$userId]),
                $this->tenantMembers->of($tenantId),
            ],
            'startsAt' => ['required', 'date'],
            'endsAt' => ['required', 'date', 'after:startsAt'],
            ...$this->extraColumns->rules($table),
        ], [], $this->extraColumns->attributes($table))->validate();

        $extraColumnValues = $this->extraColumns->values($table, $validated);

        $delegateId = (string) $validated['delegateId'];

        if ($userId !== (string) $actor->getKey()) {
            $this->accessGuard->assertMayDelegateFor($actor, $delegation->user()->firstOrFail(), $delegateId);
        }

        $startsAt = CarbonImmutable::parse((string) $validated['startsAt'])->setTimezone('UTC');
        $endsAt = CarbonImmutable::parse((string) $validated['endsAt'])->setTimezone('UTC');
        $updatedById = (string) $actor->getKey();
        $exceptId = (string) $delegation->getKey();

        return DB::transaction(function () use ($delegation, $tenantId, $userId, $delegateId, $updatedById, $startsAt, $endsAt, $exceptId, $extraColumnValues): AbsenceDelegation {
            $this->guard->assertNoOverlap($tenantId, $userId, $startsAt, $endsAt, $exceptId);

            $delegation->fill([
                ...$extraColumnValues,
                'delegate_id' => $delegateId,
                'updated_by_id' => $updatedById,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
            ]);

            $delegation->save();

            return $delegation;
        });
    }
}
