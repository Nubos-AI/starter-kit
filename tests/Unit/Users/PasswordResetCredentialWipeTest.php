<?php

declare(strict_types=1);

use App\Actions\Users\ResetUserPasswordAction;
use App\Enums\Users\UserStatus;
use App\Models\User;
use App\Support\Sso\SsoEnforcementGate;
use App\Support\Users\UserSessionInvalidator;
use Tests\Support\Doubles\StaticQueryConnection;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $ssoEnforcement = Mockery::mock(SsoEnforcementGate::class);
    $ssoEnforcement->shouldReceive('blocksLocalLogin')->andReturnFalse();
    app()->instance(SsoEnforcementGate::class, $ssoEnforcement);

    $sessionInvalidator = Mockery::mock(UserSessionInvalidator::class);
    $sessionInvalidator->shouldReceive('invalidate')->times(2);
    app()->instance(UserSessionInvalidator::class, $sessionInvalidator);

    $this->resetPasswordOf = function (?string $verifiedAt): StaticQueryConnection {
        $connection = StaticQueryConnection::install(static fn (): array => [], static fn (): int => 1);

        $user = ModelStub::make(User::class, [
            'id' => ModelStub::ulid('squatted-owner'),
            'tenant_id' => ModelStub::ulid('tenant'),
            'email' => 'victim@corp.test',
            'status' => UserStatus::Accepted->value,
            'email_verified_at' => $verifiedAt,
            'two_factor_secret' => 'attacker-totp-secret',
            'two_factor_recovery_codes' => 'attacker-recovery-codes',
            'two_factor_confirmed_at' => '2026-12-01 10:00:00',
        ]);

        app(ResetUserPasswordAction::class)->reset($user, [
            'password' => 'Victim-New-Secret-91!',
            'password_confirmation' => 'Victim-New-Secret-91!',
        ]);

        return $connection;
    };
});

afterEach(function (): void {
    StaticQueryConnection::uninstall();
});

it('removes every second factor and identity link a squatter enrolled when the owner of an unverified account resets the password, and leaves a verified account alone', function (): void {
    $unverified = ($this->resetPasswordOf)(null);
    $userUpdate = implode(' ', $unverified->writtenSqlOf('users'));

    expect($unverified->writtenSqlOf('passkeys'))->not->toBe([])
        ->and($unverified->writtenSqlOf('user_identities'))->not->toBe([])
        ->and($unverified->writtenSqlOf('push_subscriptions'))->not->toBe([])
        ->and($userUpdate)->toContain('"two_factor_secret"')
        ->and($userUpdate)->toContain('"two_factor_confirmed_at"')
        ->and($userUpdate)->toContain('"email_verified_at"');

    StaticQueryConnection::uninstall();
    $verified = ($this->resetPasswordOf)('2026-12-02 09:00:00');

    expect($verified->writtenSqlOf('passkeys'))->toBe([])
        ->and($verified->writtenSqlOf('user_identities'))->toBe([])
        ->and(implode(' ', $verified->writtenSqlOf('users')))->not->toContain('"two_factor_secret"');
});
