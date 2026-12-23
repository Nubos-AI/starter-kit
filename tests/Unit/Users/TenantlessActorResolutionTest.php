<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Users\TenantUserResolver;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\ModelStub;
use Tests\Support\QueryShape;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

it('refuses to resolve a user for an acting user without a tenant before any lookup, so tenantless accounts never reach each other', function (): void {
    $actor = ModelStub::make(User::class, ['id' => ModelStub::ulid('tenantless-actor'), 'tenant_id' => null]);
    $resolver = new TenantUserResolver;

    $refusal = null;

    try {
        QueryShape::attemptedBy(static fn (): User => $resolver->resolve($actor, ModelStub::ulid('other-tenantless-account')));
    } catch (HttpException $exception) {
        $refusal = $exception;
    }

    expect($refusal?->getStatusCode())->toBe(403);
});
