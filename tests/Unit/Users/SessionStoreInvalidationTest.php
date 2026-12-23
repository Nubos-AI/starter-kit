<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Users\UserSessionInvalidator;
use App\Support\Users\UserSessionRegistry;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Config\Repository as ConfigRepository;
use Illuminate\Session\SessionManager;
use Illuminate\Session\Store;
use Tests\Support\Doubles\StaticQueryConnection;
use Tests\Support\ModelStub;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

it('ends every tracked session of a user through the configured session store, whatever the driver, and keeps only the current one', function (): void {
    StaticQueryConnection::install(static fn (): array => [], static fn (): int => 1);

    $destroyed = [];
    $handler = Mockery::mock(SessionHandlerInterface::class);
    $handler->shouldReceive('destroy')->andReturnUsing(static function (string $id) use (&$destroyed): bool {
        $destroyed[] = $id;

        return true;
    });
    $store = Mockery::mock(Store::class);
    $store->shouldReceive('getHandler')->andReturn($handler);
    $sessions = Mockery::mock(SessionManager::class);
    $sessions->shouldReceive('driver')->andReturn($store);
    $registry = new UserSessionRegistry(new CacheRepository(new ArrayStore), new ConfigRepository(['session' => ['lifetime' => 120]]));

    $user = ModelStub::make(User::class, ['id' => ModelStub::ulid('session-owner'), 'remember_token' => 'stolen-remember-token']);
    $stranger = ModelStub::make(User::class, ['id' => ModelStub::ulid('session-stranger')]);

    $registry->remember($user, 'stolen-session');
    $registry->remember($user, 'current-session');
    $registry->remember($stranger, 'stranger-session');

    (new UserSessionInvalidator($registry, $sessions))->endInteractiveSessions($user, 'current-session');

    expect($destroyed)->toBe(['stolen-session'])
        ->and($registry->sessionIdsOf($user))->toBe(['current-session'])
        ->and($registry->sessionIdsOf($stranger))->toBe(['stranger-session'])
        ->and($user->remember_token)->toBeNull();
});
