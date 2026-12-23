<?php

declare(strict_types=1);

use App\DTOs\Scim\ScimUserChanges;
use App\Enums\Scim\ScimErrorType;
use App\Enums\Users\UserStatus;
use App\Exceptions\Scim\ScimException;
use App\Models\ScimToken;
use App\Models\User;
use App\Support\Authorization\AuthorizationDirectory;
use App\Support\Authorization\PermissionSubsetGuard;
use App\Support\Scim\ScimAccessGuard;
use App\Support\Scim\ScimUserDirectory;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $this->directory = Mockery::mock(ScimUserDirectory::class);

    $this->guard = new ScimAccessGuard(
        Mockery::mock(PermissionSubsetGuard::class),
        Mockery::mock(AuthorizationDirectory::class),
        $this->directory,
    );

    $this->token = ModelStub::make(ScimToken::class, ['id' => ModelStub::ulid('token'), 'tenant_id' => ModelStub::ulid('client-tenant')]);
});

it('keeps the scim of one tenant from rewriting the email, the name or the global status of a person who also belongs to another tenant', function (array $values, UserStatus $status, bool $isShared, bool $isRefused): void {
    $person = ModelStub::make(User::class, [
        'id' => ModelStub::ulid('person'),
        'tenant_id' => ModelStub::ulid('client-tenant'),
        'email' => 'pat@client.test',
        'first_name' => 'Pat',
        'last_name' => 'Doe',
        'status' => $status->value,
    ]);

    $this->directory->shouldReceive('sharesIdentityElsewhere')->with($person)->andReturn($isShared);

    $attempt = fn () => $this->guard->assertMayChangeIdentity($this->token, $person, new ScimUserChanges($values));

    if (!$isRefused) {
        $attempt();

        expect(true)->toBeTrue();

        return;
    }

    $refusal = null;

    try {
        $attempt();
    } catch (ScimException $exception) {
        $refusal = $exception;
    }

    expect($refusal?->scimType)->toBe(ScimErrorType::Mutability);
})->with([
    'new email of a shared person' => [['email' => 'attacker@client.test'], UserStatus::Accepted, true, true],
    'new first name of a shared person' => [['first_name' => 'Eve'], UserStatus::Accepted, true, true],
    'new last name of a shared person' => [['last_name' => 'Evil'], UserStatus::Accepted, true, true],
    'reactivating a globally blocked shared person' => [['is_active' => true], UserStatus::Blocked, true, true],
    'unchanged values of a shared person as a full replace sends them' => [['email' => 'PAT@client.test', 'first_name' => 'Pat', 'last_name' => 'Doe', 'is_active' => true, 'external_id' => 'idp-1'], UserStatus::Accepted, true, false],
    'deactivating a shared person' => [['is_active' => false], UserStatus::Accepted, true, false],
    'new email and name of a person of this tenant only' => [['email' => 'new@client.test', 'first_name' => 'Eve', 'is_active' => true], UserStatus::Blocked, false, false],
]);
