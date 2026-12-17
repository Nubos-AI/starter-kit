<?php

declare(strict_types=1);

use App\Actions\Users\ConsumeInvitationAction;
use App\Models\User;
use Tests\Support\ModelStub;
use Tests\Support\QueryShape;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

it('consumes an invitation only while the stored link is still the one presented, so a revoked or rotated link cannot take over the account', function (): void {
    $invited = ModelStub::make(User::class, ['id' => ModelStub::ulid('invited'), 'tenant_id' => ModelStub::ulid('tenant'), 'email' => 'invited@example.test', 'status' => 'invited']);

    $consumption = QueryShape::attemptedBy(fn () => (new ConsumeInvitationAction)->execute($invited, ['first_name' => 'Ada'], 'presented-token'));

    expect($consumption)->not->toBeNull()
        ->and($consumption?->sql)->toStartWith('update "users"')
        ->and($consumption?->hasBinding(hash('sha256', 'presented-token')))->toBeTrue();
});
