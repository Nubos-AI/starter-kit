<?php

declare(strict_types=1);

use App\Actions\Api\RevokeApiTokenAction;
use App\Actions\Api\RotateApiTokenAction;
use App\Support\Api\ApiAbilityMap;
use App\Support\Api\ApiTokenRightsGuard;
use App\Support\Api\TenantApiTokens;
use Illuminate\Validation\ValidationException;
use Tests\Support\AccessContext;
use Tests\Support\Doubles\StaticQueryConnection;
use Tests\Support\QueryShape;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $this->tenant = AccessContext::tenant();
    $this->owner = AccessContext::user($this->tenant, ['is_service' => false], 'token-owner');

    $this->storedToken = fn (array $abilities): Closure => fn (string $sql): array => str_starts_with($sql, 'insert')
        ? [['id' => 18]]
        : [[
            'id' => 17,
            'tokenable_type' => $this->owner->getMorphClass(),
            'tokenable_id' => $this->owner->getKey(),
            'name' => 'Laptop',
            'token' => hash('sha256', 'old-secret'),
            'abilities' => json_encode($abilities),
            'expires_at' => null,
        ]];
});

afterEach(function (): void {
    StaticQueryConnection::uninstall();
    AccessContext::forgetTenant();
});

it('revokes only inside the token collection of the acting user', function (): void {
    $shape = QueryShape::attemptedBy(function (): void {
        (new RevokeApiTokenAction)->execute($this->owner, '17');
    });

    expect($shape)->not->toBeNull()
        ->and($shape->sql)->toContain('"tokenable_id" = ?')
        ->and($shape->bindings)->toContain((string) $this->owner->getKey())
        ->and($shape->bindings)->toContain('17');
});

it('refuses to rotate a personal token a module issued and leaves it untouched, while a records token rotates', function (): void {
    $guard = Mockery::mock(ApiTokenRightsGuard::class);
    $guard->shouldReceive('assertWithinOwnRights')->once()->with($this->owner, []);

    $connection = StaticQueryConnection::install(($this->storedToken)(['charge-api:customers:read']), static fn (): int => 1);

    expect(fn () => (new RotateApiTokenAction(new ApiAbilityMap, $guard, new TenantApiTokens))->execute($this->owner, $this->owner, '17'))
        ->toThrow(ValidationException::class)
        ->and($connection->writtenSqlOf('personal_access_tokens'))->toBe([]);

    StaticQueryConnection::uninstall();
    $connection = StaticQueryConnection::install(($this->storedToken)(['records:read']), static fn (): int => 1);

    (new RotateApiTokenAction(new ApiAbilityMap, $guard, new TenantApiTokens))->execute($this->owner, $this->owner, '17');

    expect($connection->writtenSqlOf('personal_access_tokens'))->toHaveCount(2);
});
